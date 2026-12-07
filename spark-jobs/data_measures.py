import os
from pyspark.sql import SparkSession
from pyspark.sql import functions as F


def write_single_csv(df, output_dir: str) -> None:
    """كتابة DataFrame كملف CSV واحد نظيف داخل مجلد محدد."""
    (
        df.coalesce(1)
        .write.mode("overwrite")
        .option("header", "true")
        .option("encoding", "UTF-8")
        .csv(output_dir)
    )


def compute_missing_stats(spark, df, stage_name: str, total_rows: int):
    """حساب عدد ونسبة القيم الناقصة (بما فيها النصوص الفارغة) لكل عمود."""
    if total_rows == 0:
        return [
            (stage_name, col_name, 0, 0, 0.0)
            for col_name in df.columns
        ]

    exprs = []
    for col_name, col_type in df.dtypes:
        if col_type == "string":
            cond = F.col(col_name).isNull() | (F.trim(F.col(col_name)) == "")
        else:
            cond = F.col(col_name).isNull()
        exprs.append(F.sum(F.when(cond, 1).otherwise(0)).alias(col_name))

    counts_row = df.agg(*exprs).collect()[0].asDict()

    rows = []
    for col_name in df.columns:
        missing_cnt = int(counts_row[col_name] or 0)
        pct = round((missing_cnt / total_rows) * 100.0, 4)
        rows.append((stage_name, col_name, int(total_rows), missing_cnt, pct))
    return rows


def main() -> None:
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-DataMeasures")
        .getOrCreate()
    )

    raw_path = os.getenv("INPUT_RAW_PATH", "data/processed/online_retail_II_loaded")
    clean_path = os.getenv("INPUT_CLEAN_PATH", "data/processed/online_retail_II_cleaned")
    output_base = os.getenv("OUTPUT_MEASURES_PATH", "data/processed/measures")

    df_raw = spark.read.parquet(raw_path).cache()
    df_clean = spark.read.parquet(clean_path).cache()

    raw_rows = df_raw.count()
    clean_rows = df_clean.count()
    clean_cols = len(df_clean.columns)

    # 1. حجم البيانات النظيفة (عدد الصفوف وعدد الأعمدة)
    shape_df = spark.createDataFrame(
        [(int(raw_rows), int(clean_rows), int(clean_cols))],
        ["raw_row_count", "clean_row_count", "clean_column_count"],
    )

    # 2. أنواع الأعمدة في البيانات النظيفة
    schema_df = spark.createDataFrame(
        [(col_name, col_type) for col_name, col_type in df_clean.dtypes],
        ["column_name", "data_type"],
    )

    # 3. نسبة القيم الناقصة: قبل التنظيف (الخام) وبعده (النظيف) معاً
    raw_missing = compute_missing_stats(spark, df_raw, "raw_loaded", raw_rows)
    clean_missing = compute_missing_stats(spark, df_clean, "cleaned", clean_rows)
    missing_comparison_df = spark.createDataFrame(
        raw_missing + clean_missing,
        ["stage", "column_name", "total_rows", "missing_count", "missing_percentage"],
    )

    # 4. القيم المتميزة في Customer ID و StockCode (على البيانات النظيفة)
    distinct_row = df_clean.agg(
        F.countDistinct(F.col("Customer ID")).alias("distinct_customer_id"),
        F.countDistinct(F.col("StockCode")).alias("distinct_stock_code"),
    ).collect()[0]

    distinct_df = spark.createDataFrame(
        [
            ("Customer ID", int(distinct_row["distinct_customer_id"])),
            ("StockCode", int(distinct_row["distinct_stock_code"])),
        ],
        ["column_name", "distinct_count"],
    )

# 5. الحد الأدنى والأعلى والمتوسط والوسيط (median) لـ Quantity و Price (على البيانات النظيفة)
    qp_stats = df_clean.agg(
        F.min(F.col("Quantity").cast("double")).alias("qty_min"),
        F.max(F.col("Quantity").cast("double")).alias("qty_max"),
        F.mean(F.col("Quantity").cast("double")).alias("qty_mean"),
        F.expr("percentile_approx(CAST(Quantity AS DOUBLE), 0.5)").alias("qty_median"),
        F.min(F.col("Price").cast("double")).alias("price_min"),
        F.max(F.col("Price").cast("double")).alias("price_max"),
        F.mean(F.col("Price").cast("double")).alias("price_mean"),
        F.expr("percentile_approx(CAST(Price AS DOUBLE), 0.5)").alias("price_median"),
        F.sum(F.when(F.col("Price") < 0.01, 1).otherwise(0)).alias("price_lt_0_01_count"),
        F.sum(F.when(F.col("Price") >= 1000, 1).otherwise(0)).alias("price_ge_1000_count"),
        F.sum(F.when(F.col("Quantity") >= 1000, 1).otherwise(0)).alias("quantity_ge_1000_count"),
        F.expr("percentile_approx(CAST(Quantity AS DOUBLE), 0.99)").alias("quantity_p99"),
        F.expr("percentile_approx(CAST(Price AS DOUBLE), 0.99)").alias("price_p99"),
    ).collect()[0]

    desc_df = spark.createDataFrame(
        [
            (
                "min",
                float(qp_stats["qty_min"] or 0.0),
                float(qp_stats["price_min"] or 0.0),
            ),
            (
                "max",
                float(qp_stats["qty_max"] or 0.0),
                float(qp_stats["price_max"] or 0.0),
            ),
            (
                "mean",
                round(float(qp_stats["qty_mean"] or 0.0), 4),
                round(float(qp_stats["price_mean"] or 0.0), 4),
            ),
            (
                "median",
                float(qp_stats["qty_median"] or 0.0),
                float(qp_stats["price_median"] or 0.0),
            ),
        ],
        ["summary", "Quantity", "Price"],
    )

    small_price_count = int(qp_stats["price_lt_0_01_count"] or 0)
    small_price_df = df_clean.filter(F.col("Price") < 0.01)

    outliers_df = spark.createDataFrame(
        [
            (
                small_price_count,
                int(qp_stats["price_ge_1000_count"] or 0),
                int(qp_stats["quantity_ge_1000_count"] or 0),
                float(qp_stats["quantity_p99"] or 0.0),
                float(qp_stats["price_p99"] or 0.0),
            )
        ],
        [
            "price_lt_0_01_count",
            "price_ge_1000_count",
            "quantity_ge_1000_count",
            "quantity_p99",
            "price_p99",
        ],
    )
    # 6. فحص الأسعار الصغيرة (Price < 0.01) والقيم المتطرفة العليا في البيانات النظيفة
    small_price_df = df_clean.filter(F.col("Price") < 0.01)
    small_price_count = small_price_df.count()

    extremes_summary = df_clean.agg(
        F.sum(F.when(F.col("Price") < 0.01, 1).otherwise(0)).alias("price_lt_0_01_count"),
        F.sum(F.when(F.col("Price") >= 1000, 1).otherwise(0)).alias("price_ge_1000_count"),
        F.sum(F.when(F.col("Quantity") >= 1000, 1).otherwise(0)).alias("quantity_ge_1000_count"),
        F.expr("percentile_approx(Quantity, 0.99)").alias("quantity_p99"),
        F.expr("percentile_approx(Price, 0.99)").alias("price_p99"),
    ).collect()[0]

    outliers_df = spark.createDataFrame(
        [
            (
                int(extremes_summary["price_lt_0_01_count"] or 0),
                int(extremes_summary["price_ge_1000_count"] or 0),
                int(extremes_summary["quantity_ge_1000_count"] or 0),
                float(extremes_summary["quantity_p99"] or 0.0),
                float(extremes_summary["price_p99"] or 0.0),
            )
        ],
        [
            "price_lt_0_01_count",
            "price_ge_1000_count",
            "quantity_ge_1000_count",
            "quantity_p99",
            "price_p99",
        ],
    )

    # 7. فحص الصفوف المكررة الكاملة قبل التنظيف وبعده
    raw_distinct_rows = df_raw.dropDuplicates().count()
    raw_exact_duplicates = raw_rows - raw_distinct_rows

    # لاحظ: clean_data.py نفّذ dropDuplicates() سابقاً، لكن نتحقق هنا لأي تكرارات متبقية أو مقارنة بالخام
    clean_distinct_rows = df_clean.dropDuplicates().count()
    clean_exact_duplicates = clean_rows - clean_distinct_rows

    duplicates_df = spark.createDataFrame(
        [
            (
                "raw_loaded",
                int(raw_rows),
                int(raw_distinct_rows),
                int(raw_exact_duplicates),
                round((raw_exact_duplicates / raw_rows) * 100.0, 4) if raw_rows else 0.0,
            ),
            (
                "cleaned",
                int(clean_rows),
                int(clean_distinct_rows),
                int(clean_exact_duplicates),
                round((clean_exact_duplicates / clean_rows) * 100.0, 4) if clean_rows else 0.0,
            ),
        ],
        [
            "stage",
            "total_rows",
            "distinct_full_rows",
            "exact_duplicate_rows",
            "duplicate_percentage",
        ],
    )

    # حفظ النتائج بصيغة CSV
    write_single_csv(shape_df, f"{output_base}/dataset_shape")
    write_single_csv(schema_df, f"{output_base}/column_types")
    write_single_csv(missing_comparison_df, f"{output_base}/missing_percentage_comparison")
    write_single_csv(distinct_df, f"{output_base}/distinct_counts")
    write_single_csv(desc_df, f"{output_base}/quantity_price_summary")
    write_single_csv(outliers_df, f"{output_base}/outliers_check")
    write_single_csv(duplicates_df, f"{output_base}/duplicates_check")

    # طباعة ملخص واضح في الطرفية
    print("=== 1. Missing Percentage Comparison (Raw vs Cleaned) ===")
    missing_comparison_df.show(30, truncate=False)

    print(f"=== 2. Small Price Check (Price < 0.01): {small_price_count:,} rows ===")
    small_price_df.select("Invoice", "StockCode", "Description", "Quantity", "Price", "Customer ID", "Country").show(15, truncate=False)

    print("=== 3. Extremes & Percentiles (Cleaned) ===")
    outliers_df.show(truncate=False)

    print("=== 4. Top 10 Highest Quantity Rows (Cleaned) ===")
    df_clean.orderBy(F.col("Quantity").desc()).select("Invoice", "StockCode", "Description", "Quantity", "Price", "Customer ID", "Country").show(10, truncate=False)

    print("=== 5. Top 10 Highest Price Rows (Cleaned) ===")
    df_clean.orderBy(F.col("Price").desc()).select("Invoice", "StockCode", "Description", "Quantity", "Price", "Customer ID", "Country").show(10, truncate=False)

    print("=== 6. Exact Duplicate Rows Check ===")
    duplicates_df.show(truncate=False)

    print(f"\nتم تحديث وحفظ جميع المقاييس والفحوصات في: {output_base}/")

    df_raw.unpersist()
    df_clean.unpersist()
    spark.stop()


if __name__ == "__main__":
    main()
