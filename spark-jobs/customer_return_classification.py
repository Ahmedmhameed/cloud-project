import os
from datetime import timedelta

from pyspark.sql import SparkSession
from pyspark.sql import functions as F
from pyspark.ml.feature import VectorAssembler
from pyspark.ml.classification import RandomForestClassifier
from pyspark.ml.evaluation import BinaryClassificationEvaluator
from pyspark.ml.functions import vector_to_array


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
        "OUTPUT_CLASSIFICATION_METRICS_PATH",
        "data/processed/classification/metrics"
    )

    predictions_path = os.getenv(
        "OUTPUT_CLASSIFICATION_PREDICTIONS_PATH",
        "data/processed/classification/predictions"
    )

    confusion_path = os.getenv(
        "OUTPUT_CLASSIFICATION_CONFUSION_PATH",
        "data/processed/classification/confusion_matrix"
    )

    # 1. Load cleaned data
    df = (
        spark.read.parquet(input_path)
        .filter(F.col("Customer ID").isNotNull())
        .filter(F.col("Quantity") > 0)
        .filter(F.col("Price") > 0)
        .filter(
            ~F.upper(F.trim(F.col("StockCode"))).isin(
                "M", "POST", "BANK CHARGES"
            )
        )
        .withColumn(
            "sale_date",
            F.to_date("InvoiceDate")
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

    # 3. Extract historical customer features
    customer_features = (
        historical_data.groupBy("Customer ID")
        .agg(
            F.countDistinct("Invoice").alias("invoice_count"),
            F.sum("Quantity").cast("double").alias("total_quantity"),
            F.avg("Price").cast("double").alias("avg_price"),
            F.sum("line_total").cast("double").alias("total_spend"),
            F.countDistinct("StockCode").alias("distinct_products"),
            F.max("sale_date").alias("last_purchase")
        )
        .withColumn(
            "recency_days",
            F.datediff(
                F.lit(cutoff_date),
                F.col("last_purchase")
            )
        )
    )

    # 4. Create binary classification labels
    returning_customers = (
        future_data.select("Customer ID")
        .distinct()
        .withColumn("label", F.lit(1.0))
    )

    dataset = (
        customer_features.join(
            returning_customers,
            on="Customer ID",
            how="left"
        )
        .fillna({"label": 0.0})
    )

    # 5. Assemble model features
    feature_columns = [
        "invoice_count",
        "total_quantity",
        "avg_price",
        "total_spend",
        "distinct_products",
        "recency_days",
    ]

    assembler = VectorAssembler(
        inputCols=feature_columns,
        outputCol="features"
    )

    dataset = assembler.transform(dataset)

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
            "Insufficient customer data for classification."
        )

    if train_data.select("label").distinct().count() < 2:
        raise ValueError(
            "Training data must contain both classes."
        )

    if test_data.select("label").distinct().count() < 2:
        raise ValueError(
            "Testing data must contain both classes."
        )

    # 7. Train Random Forest model
    classifier = RandomForestClassifier(
        featuresCol="features",
        labelCol="label",
        predictionCol="prediction",
        numTrees=60,
        maxDepth=6,
        seed=42
    )

    model = classifier.fit(train_data)

    # 8. Generate classification predictions
    predictions = (
        model.transform(test_data)
        .withColumn(
            "return_probability",
            vector_to_array(F.col("probability"))[1]
        )
        .cache()
    )

    # 9. Calculate confusion matrix
    counts = predictions.agg(
        F.sum(
            F.when(
                (F.col("label") == 1) &
                (F.col("prediction") == 1),
                1
            ).otherwise(0)
        ).alias("tp"),

        F.sum(
            F.when(
                (F.col("label") == 0) &
                (F.col("prediction") == 0),
                1
            ).otherwise(0)
        ).alias("tn"),

        F.sum(
            F.when(
                (F.col("label") == 0) &
                (F.col("prediction") == 1),
                1
            ).otherwise(0)
        ).alias("fp"),

        F.sum(
            F.when(
                (F.col("label") == 1) &
                (F.col("prediction") == 0),
                1
            ).otherwise(0)
        ).alias("fn")

    ).first()

    tp = int(counts["tp"])
    tn = int(counts["tn"])
    fp = int(counts["fp"])
    fn = int(counts["fn"])

    accuracy = (tp + tn) / test_count

    precision = (
        tp / (tp + fp)
        if tp + fp > 0 else 0.0
    )

    recall = (
        tp / (tp + fn)
        if tp + fn > 0 else 0.0
    )

    f1 = (
        2 * precision * recall / (precision + recall)
        if precision + recall > 0 else 0.0
    )

    # 10. Calculate AUC-ROC and AUC-PR
    roc_evaluator = BinaryClassificationEvaluator(
        labelCol="label",
        rawPredictionCol="rawPrediction",
        metricName="areaUnderROC"
    )

    pr_evaluator = BinaryClassificationEvaluator(
        labelCol="label",
        rawPredictionCol="rawPrediction",
        metricName="areaUnderPR"
    )

    auc_roc = roc_evaluator.evaluate(predictions)
    auc_pr = pr_evaluator.evaluate(predictions)

    # 11. Majority-class baseline
    majority_label = (
        train_data.groupBy("label")
        .count()
        .orderBy(F.desc("count"), F.asc("label"))
        .first()["label"]
    )

    baseline_accuracy = (
        test_data.filter(
            F.col("label") == majority_label
        ).count() / test_count
    )

    # 12. Evaluation metrics
    metrics = spark.createDataFrame(
        [
            ("algorithm", "Random Forest Classification"),
            ("target_period_start", str(cutoff_date)),
            ("target_period_end", str(last_date)),
            ("training_customers", str(train_count)),
            ("testing_customers", str(test_count)),
            ("accuracy", f"{accuracy:.4f}"),
            ("precision", f"{precision:.4f}"),
            ("recall", f"{recall:.4f}"),
            ("f1_score", f"{f1:.4f}"),
            ("auc_roc", f"{auc_roc:.4f}"),
            ("auc_pr", f"{auc_pr:.4f}"),
            ("baseline_accuracy", f"{baseline_accuracy:.4f}"),
            ("num_trees", "60"),
            ("max_depth", "6"),
        ],
        ["metric", "value"]
    )

    # 13. Confusion matrix table
    confusion_matrix = spark.createDataFrame(
        [
            (0, 0, tn),
            (0, 1, fp),
            (1, 0, fn),
            (1, 1, tp),
        ],
        ["actual_class", "predicted_class", "customer_count"]
    )

    # 14. Prepare classification results
    results = predictions.select(
        "Customer ID",
        "invoice_count",
        "total_quantity",
        F.round("avg_price", 2).alias("avg_price"),
        F.round("total_spend", 2).alias("total_spend"),
        "distinct_products",
        "recency_days",
        F.col("label").cast("int").alias("actual_class"),
        F.col("prediction").cast("int").alias("predicted_class"),
        F.round("return_probability", 4).alias("return_probability")
    ).orderBy("Customer ID")

    print("=== Classification Metrics ===")
    metrics.show(truncate=False)

    print("=== Confusion Matrix ===")
    confusion_matrix.show(truncate=False)

    print("=== Customer Classification Results ===")
    results.show(20, truncate=False)

    # 15. Save results
    write_single_csv(metrics, metrics_path)
    write_single_csv(results, predictions_path)
    write_single_csv(confusion_matrix, confusion_path)

    print("Random Forest completed successfully.")

    predictions.unpersist()
    train_data.unpersist()
    test_data.unpersist()
    df.unpersist()


def main():
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-CustomerReturn-RandomForest")
        .getOrCreate()
    )

    spark.sparkContext.setLogLevel("WARN")

    try:
        run(spark)
    finally:
        spark.stop()


if __name__ == "__main__":
    main()