import os
from pyspark.sql import SparkSession
from pyspark.sql import functions as F
from pyspark.ml import Pipeline
from pyspark.ml.feature import SQLTransformer, VectorAssembler, StandardScaler
from pyspark.ml.clustering import KMeans
from pyspark.ml.evaluation import ClusteringEvaluator


def write_single_csv(df, output_dir: str) -> None:
    """كتابة DataFrame كملف CSV واحد نظيف داخل مجلد محدد."""
    (
        df.coalesce(1)
        .write.mode("overwrite")
        .option("header", "true")
        .option("encoding", "UTF-8")
        .csv(output_dir)
    )


def _run(spark: SparkSession) -> None:
    input_path = os.getenv("INPUT_CLEAN_PATH", "data/processed/online_retail_II_cleaned")
    features_out_path = os.getenv("OUTPUT_CUSTOMER_FEATURES_PATH", "data/processed/customer_features")
    eval_out_path = os.getenv("OUTPUT_KMEANS_EVAL_PATH", "data/processed/clustering/k_selection_metrics")
    clustered_out_path = os.getenv("OUTPUT_CLUSTERED_PATH", "data/processed/clustering/customers_clustered")

    excluded_stock_codes = ["M", "POST", "BANK CHARGES"]

    df = spark.read.parquet(input_path).filter(F.col("Customer ID").isNotNull()).cache()
    clean_distinct_customers = df.select("Customer ID").distinct().count()

    # 1. استبعاد البنود غير السلعية وحساب قيمة البند
    df_sales = (
        df.filter(~F.upper(F.trim(F.col("StockCode"))).isin(excluded_stock_codes))
        .withColumn("line_total", F.col("Quantity").cast("double") * F.col("Price").cast("double"))
    )

    # 2. تجميع المقاييس الخمسة لكل عميل
    customer_features = (
        df_sales.groupBy("Customer ID")
        .agg(
            F.countDistinct("Invoice").alias("invoice_count"),
            F.sum("Quantity").cast("double").alias("total_quantity"),
            F.avg("Price").cast("double").alias("avg_price"),
            F.sum("line_total").cast("double").alias("total_spend"),
            F.countDistinct("StockCode").alias("distinct_products"),
        )
        .filter(F.col("total_spend") > 0)
        .cache()
    )

    total_customers = customer_features.count()
    excluded_customers_count = clean_distinct_customers - total_customers

    distinct_feature_profiles = customer_features.select(
        "invoice_count",
        "total_quantity",
        "avg_price",
        "total_spend",
        "distinct_products",
    ).distinct().count()

    max_k = min(8, total_customers - 1, distinct_feature_profiles)

    if max_k < 2:
        raise ValueError(
            "Not enough distinct customer profiles for K-Means clustering."
        )

    print(f"Maximum allowed k: {max_k}")
    print(f"=== إجمالي العملاء المتميزين في البيانات النظيفة: {clean_distinct_customers:,} ===")
    print(f"=== إجمالي العملاء الداخلين في التجميع: {total_customers:,} ===")
    print(f"=== excluded_customers_count: {excluded_customers_count} ===")

    write_single_csv(customer_features, features_out_path)

    # 3. مراحل خط المعالجة (Pipeline): LOG1P -> VectorAssembler -> StandardScaler -> KMeans
    log_transformer = SQLTransformer(
        statement="""
        SELECT
            *,
            LOG1P(CAST(total_quantity AS DOUBLE)) AS log_total_quantity,
            LOG1P(CAST(avg_price AS DOUBLE)) AS log_avg_price,
            LOG1P(CAST(total_spend AS DOUBLE)) AS log_total_spend
        FROM __THIS__
        """
    )

    scaled_feature_cols = [
        "invoice_count",
        "log_total_quantity",
        "log_avg_price",
        "log_total_spend",
        "distinct_products",
    ]

    assembler = VectorAssembler(inputCols=scaled_feature_cols, outputCol="raw_features")
    scaler = StandardScaler(
        inputCol="raw_features",
        outputCol="scaled_features",
        withStd=True,
        withMean=True,
    )

    # 4. تجربة قيم k من 2 إلى 8 ومقارنة WSSSE و Silhouette وحجم أصغر عنقود
    evaluator = ClusteringEvaluator(
        featuresCol="scaled_features",
        predictionCol="cluster",
        metricName="silhouette",
        distanceMeasure="squaredEuclidean",
    )

    eval_records = []
    models_by_k = {}

    for k in range(2, max_k + 1):
        kmeans = KMeans(
            featuresCol="scaled_features",
            predictionCol="cluster",
            k=k,
            seed=42,
            maxIter=50,
        )
        full_pipeline = Pipeline(stages=[log_transformer, assembler, scaler, kmeans])
        fitted_pipeline = full_pipeline.fit(customer_features)
        kmeans_model = fitted_pipeline.stages[-1]
        predictions = fitted_pipeline.transform(customer_features)

        cluster_counts = [
            int(row["cnt"])
            for row in predictions.groupBy("cluster").agg(F.count("*").alias("cnt")).collect()
        ]

        if len(cluster_counts) != k:
            print(f"Skipping k={k}: insufficient distinct clusters.")
            continue

        wssse = float(kmeans_model.summary.trainingCost)
        silhouette = float(evaluator.evaluate(predictions))
        min_cluster_size = min(cluster_counts) if cluster_counts else 0
        min_cluster_pct = round((min_cluster_size / total_customers) * 100.0, 2) if total_customers else 0.0

        eval_records.append(
            (k, round(wssse, 4), round(silhouette, 4), min_cluster_size, min_cluster_pct)
        )
        models_by_k[k] = (fitted_pipeline, predictions)
        print(
            f"k={k} -> WSSSE={wssse:,.4f} | Silhouette={silhouette:.4f} | "
            f"MinCluster={min_cluster_size} ({min_cluster_pct}%)"
        )

    if not eval_records:
        raise ValueError("No valid K-Means clustering results were generated.")

    eval_df = spark.createDataFrame(
        eval_records,
        ["k", "wssse", "silhouette", "min_cluster_size", "min_cluster_pct"],
    ).orderBy("k")

    print(f"\n=== جدول مقارنة قيم k (من 2 إلى {max_k}) ===")
    eval_df.show(truncate=False)
    write_single_csv(eval_df, eval_out_path)

    # 5. اختيار k بأعلى Silhouette مع بقاء أصغر عنقود >= 5% إن أمكن
    valid_candidates = [r for r in eval_records if r[4] >= 5.0]
    if valid_candidates:
        best_row = max(valid_candidates, key=lambda r: r[2])
        selection_reason = "أعلى Silhouette مع بقاء أصغر عنقود >= 5% من العملاء"
    else:
        best_row = max(eval_records, key=lambda r: r[2])
        selection_reason = "أعلى Silhouette عبر k=2..8 (لا يوجد k يحقق >= 5% لأصغر عنقود)"

    best_k = best_row[0]
    print(f"\n=== k المختار: {best_k} | السبب: {selection_reason} ===")

    _, best_predictions = models_by_k[best_k]

    cluster_summary = (
        best_predictions.groupBy("cluster")
        .agg(
            F.count("Customer ID").alias("customer_count"),
            F.round((F.count("Customer ID") / F.lit(total_customers)) * 100.0, 2).alias("customer_pct"),
            F.round(F.avg("invoice_count"), 2).alias("avg_invoices"),
            F.round(F.avg("total_quantity"), 2).alias("avg_total_quantity"),
            F.round(F.avg("avg_price"), 2).alias("avg_unit_price"),
            F.round(F.avg("total_spend"), 2).alias("avg_total_spend"),
            F.round(F.avg("distinct_products"), 2).alias("avg_distinct_products"),
        )
        .orderBy("cluster")
    )

    print("=== جدول العناقيد عند k المختار ===")
    cluster_summary.show(truncate=False)

    customer_clusters_out = best_predictions.select(
        "Customer ID",
        "invoice_count",
        "total_quantity",
        "avg_price",
        "total_spend",
        "distinct_products",
        "cluster",
    )
    write_single_csv(customer_clusters_out, clustered_out_path)
    write_single_csv(cluster_summary, f"{clustered_out_path}_summary")

    df.unpersist()
    customer_features.unpersist()


def main() -> None:
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-CustomerClustering-LogScaled")
        .getOrCreate()
    )
    try:
        _run(spark)
    finally:
        spark.stop()


if __name__ == "__main__":
    main()
