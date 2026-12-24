import os
import math
from datetime import timedelta

from pyspark.sql import SparkSession
from pyspark.sql import functions as F
from pyspark.ml.feature import VectorAssembler
from pyspark.ml.regression import LinearRegression


def write_single_csv(df, output_path):
    (
        df.coalesce(1)
        .write.mode("overwrite")
        .option("header", "true")
        .option("encoding", "UTF-8")
        .csv(output_path)
    )


def run(spark):
    input_path = os.getenv(
        "INPUT_CLEAN_PATH",
        "data/processed/online_retail_II_cleaned"
    )

    metrics_path = os.getenv(
        "OUTPUT_REGRESSION_METRICS_PATH",
        "data/processed/regression/metrics"
    )

    predictions_path = os.getenv(
        "OUTPUT_REGRESSION_PREDICTIONS_PATH",
        "data/processed/regression/predictions"
    )

    # 1. Load cleaned data
    df = spark.read.parquet(input_path)

    df = (
        df.filter(F.col("Customer ID").isNotNull())
        .filter(F.col("Quantity") > 0)
        .filter(F.col("Price") > 0)
        .filter(
            ~F.upper(F.trim(F.col("StockCode"))).isin(
                "M", "POST", "BANK CHARGES"
            )
        )
        .withColumn(
            "sale_date",
            F.to_date(F.col("InvoiceDate"))
        )
        .filter(F.col("sale_date").isNotNull())
        .withColumn(
            "line_total",
            F.col("Quantity") * F.col("Price")
        )
        .cache()
    )

    # 2. Define historical and target periods
    last_date = df.agg(
        F.max("sale_date")
    ).first()[0]

    if last_date is None:
        raise ValueError("No valid sales data found.")

    cutoff_date = last_date - timedelta(days=89)

    historical_data = df.filter(
        F.col("sale_date") < F.lit(cutoff_date)
    )

    future_data = df.filter(
        F.col("sale_date") >= F.lit(cutoff_date)
    )

    print(f"Target period starts: {cutoff_date}")
    print(f"Target period ends: {last_date}")

    # 3. Historical customer features
    customer_features = (
        historical_data.groupBy("Customer ID")
        .agg(
            F.countDistinct("Invoice").alias("invoice_count"),
            F.sum("Quantity").cast("double").alias("total_quantity"),
            F.avg("Price").cast("double").alias("avg_price"),
            F.sum("line_total").cast("double").alias("total_spend"),
            F.countDistinct("StockCode").alias("distinct_products"),
        )
    )

    # 4. Actual customer spending in target period
    customer_labels = (
        future_data.groupBy("Customer ID")
        .agg(
            F.sum("line_total")
            .cast("double")
            .alias("label")
        )
    )

    dataset = (
        customer_features.join(
            customer_labels,
            on="Customer ID",
            how="left"
        )
        .fillna({"label": 0.0})
    )

    # 5. Assemble input features
    feature_columns = [
        "invoice_count",
        "total_quantity",
        "avg_price",
        "total_spend",
        "distinct_products",
    ]

    assembler = VectorAssembler(
        inputCols=feature_columns,
        outputCol="features"
    )

    dataset = assembler.transform(dataset).cache()

    # 6. Reproducible 80/20 customer split
    dataset = dataset.withColumn(
        "split_bucket",
        F.pmod(
            F.xxhash64(F.col("Customer ID")),
            F.lit(100)
        )
    )

    train_data = dataset.filter(
        F.col("split_bucket") < 80
    ).cache()

    test_data = dataset.filter(
        F.col("split_bucket") >= 80
    ).cache()

    train_count = train_data.count()
    test_count = test_data.count()

    print(f"Training customers: {train_count}")
    print(f"Testing customers: {test_count}")

    if train_count < 10 or test_count < 2:
        raise ValueError(
            "Insufficient customer data for regression."
        )

    # 7. Train Linear Regression model
    regression = LinearRegression(
        featuresCol="features",
        labelCol="label",
        predictionCol="prediction",
        maxIter=50,
        regParam=0.1,
        elasticNetParam=0.0,
        standardization=True,
        solver="l-bfgs"
    )

    model = regression.fit(train_data)

    # 8. Generate spending predictions
    predictions = (
        model.transform(test_data)
        .withColumn(
            "predicted_spend",
            F.greatest(
                F.col("prediction"),
                F.lit(0.0)
            )
        )
        .withColumn(
            "actual_spend",
            F.col("label")
        )
        .withColumn(
            "absolute_error",
            F.abs(
                F.col("actual_spend")
                - F.col("predicted_spend")
            )
        )
        .cache()
    )

    # 9. Calculate baseline and model metrics
    baseline_mean = train_data.agg(
        F.avg("label")
    ).first()[0]

    evaluation = predictions.agg(
        F.avg(
            F.pow(
                F.col("actual_spend")
                - F.col("predicted_spend"), 2
            )
        ).alias("mse"),

        F.avg("absolute_error").alias("mae"),

        F.var_pop("actual_spend").alias("variance"),

        F.avg(
            F.pow(
                F.col("actual_spend")
                - F.lit(baseline_mean), 2
            )
        ).alias("baseline_mse"),

        F.avg(
            F.abs(
                F.col("actual_spend")
                - F.lit(baseline_mean)
            )
        ).alias("baseline_mae")
    ).first()

    rmse = math.sqrt(evaluation["mse"])
    mae = evaluation["mae"]
    baseline_rmse = math.sqrt(
        evaluation["baseline_mse"]
    )

    variance = evaluation["variance"]

    r2 = (
        1.0 - evaluation["mse"] / variance
        if variance and variance > 0
        else None
    )

    # 10. Save evaluation metrics
    metrics = spark.createDataFrame(
        [
            ("algorithm", "Linear Regression"),
            ("target_period_start", str(cutoff_date)),
            ("target_period_end", str(last_date)),
            ("training_customers", str(train_count)),
            ("testing_customers", str(test_count)),
            ("rmse", f"{rmse:.4f}"),
            ("mae", f"{mae:.4f}"),
            ("r2", f"{r2:.4f}" if r2 is not None else "N/A"),
            ("baseline_rmse", f"{baseline_rmse:.4f}"),
            ("baseline_mae", f"{evaluation['baseline_mae']:.4f}"),
        ],
        ["metric", "value"]
    )

    # 11. Prepare prediction results
    results = predictions.select(
        "Customer ID",
        "invoice_count",
        "total_quantity",
        F.round("avg_price", 2).alias("avg_price"),
        F.round("total_spend", 2).alias("total_spend"),
        "distinct_products",
        F.round("actual_spend", 2).alias("actual_spend"),
        F.round("predicted_spend", 2).alias("predicted_spend"),
        F.round("absolute_error", 2).alias("absolute_error")
    ).orderBy("Customer ID")

    print("=== Regression Evaluation ===")
    metrics.show(truncate=False)

    print("=== Customer Spend Predictions ===")
    results.show(20, truncate=False)

    # 12. Save results
    write_single_csv(metrics, metrics_path)
    write_single_csv(results, predictions_path)

    print("Regression completed successfully.")

    predictions.unpersist()
    train_data.unpersist()
    test_data.unpersist()
    df.unpersist()


def main():
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-CustomerSpendRegression")
        .getOrCreate()
    )

    spark.sparkContext.setLogLevel("WARN")

    try:
        run(spark)
    finally:
        spark.stop()


if __name__ == "__main__":
    main()