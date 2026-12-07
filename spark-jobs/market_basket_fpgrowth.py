import os
from pyspark.sql import SparkSession
from pyspark.sql import functions as F
from pyspark.ml.fpm import FPGrowth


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
    rules_out_path = os.getenv("OUTPUT_FPGROWTH_RULES_PATH", "data/processed/fpm/association_rules")
    freq_out_path = os.getenv("OUTPUT_FPGROWTH_FREQ_PATH", "data/processed/fpm/frequent_itemsets")

    excluded_stock_codes = ["M", "POST", "BANK CHARGES"]

    min_support = float(os.getenv("FPGROWTH_MIN_SUPPORT", "0.015"))
    min_confidence = float(os.getenv("FPGROWTH_MIN_CONFIDENCE", "0.35"))
    max_basket_size = int(os.getenv("FPGROWTH_MAX_BASKET_SIZE", "50"))

    df = spark.read.parquet(input_path).cache()

    # 1. تصفية السجلات السلعية الصالحة وتنظيف الوصف
    df_items = (
        df.filter(F.col("Invoice").isNotNull())
        .filter(F.col("Description").isNotNull())
        .filter(~F.upper(F.trim(F.col("StockCode"))).isin(excluded_stock_codes))
        .withColumn("item", F.trim(F.col("Description")))
        .filter(F.col("item") != "")
    )

    # 2. تكوين سلة المشتريات لكل فاتورة واستبعاد الفواتير المفردة (< 2) والفواتير الضخمة (> 50)
    all_baskets_df = (
        df_items.groupBy("Invoice")
        .agg(F.array_distinct(F.collect_set("item")).alias("items"))
        .withColumn("basket_size", F.size("items"))
    )

    baskets_df = (
        all_baskets_df.filter((F.col("basket_size") >= 2) & (F.col("basket_size") <= max_basket_size))
        .select("Invoice", "items")
        .cache()
    )

    excluded_large_baskets = all_baskets_df.filter(F.col("basket_size") > max_basket_size).count()
    total_baskets = baskets_df.count()

    print(f"=== الفواتير الضخمة المستبعدة (> {max_basket_size} منتجاً): {excluded_large_baskets:,} ===")
    print(f"=== إجمالي الفواتير النظيفة المعتمدة في التحليل (2..{max_basket_size} منتجاً): {total_baskets:,} ===")

    # 3. تطبيق خوارزمية FP-Growth
    fp_growth = FPGrowth(
        itemsCol="items",
        minSupport=min_support,
        minConfidence=min_confidence,
    )
    model = fp_growth.fit(baskets_df)

    # 4. استخراج المجموعات المتكررة وقواعد الارتباط مع مقياس Support × Confidence
    freq_itemsets_df = model.freqItemsets.orderBy(F.col("freq").desc())

    rules_df = (
        model.associationRules
        .withColumn("support_x_confidence", F.col("support") * F.col("confidence"))
        .orderBy(
            F.col("support_x_confidence").desc(),
            F.col("lift").desc(),
        )
    )

    rules_count = rules_df.count()
    freq_count = freq_itemsets_df.count()

    print(f"\n=== إعدادات FP-Growth: minSupport={min_support}, minConfidence={min_confidence}, maxBasketSize={max_basket_size} ===")
    print(f"=== عدد المجموعات المتكررة (Frequent Itemsets): {freq_count:,} ===")
    print(f"=== عدد قواعد الارتباط (Association Rules): {rules_count:,} ===")

    print("\n=== أعلى 15 مجموعة متكررة (Frequent Itemsets) ===")
    freq_itemsets_df.show(15, truncate=False)

    print("\n=== أعلى 20 قاعدة ارتباط مرتبة حسب (Support × Confidence) ===")
    rules_df.show(20, truncate=False)

    # 5. حفظ النتائج بصيغة CSV
    freq_export_df = freq_itemsets_df.withColumn(
        "items_str", F.concat_ws(" | ", F.col("items"))
    ).select("items_str", "freq")

    rules_export_df = rules_df.select(
        F.concat_ws(" | ", F.col("antecedent")).alias("antecedent"),
        F.concat_ws(" | ", F.col("consequent")).alias("consequent"),
        F.round(F.col("support"), 6).alias("support"),
        F.round(F.col("confidence"), 6).alias("confidence"),
        F.round(F.col("support_x_confidence"), 6).alias("support_x_confidence"),
        F.round(F.col("lift"), 6).alias("lift"),
    )

    write_single_csv(freq_export_df, freq_out_path)
    write_single_csv(rules_export_df, rules_out_path)

    df.unpersist()
    baskets_df.unpersist()


def main() -> None:
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-MarketBasket-FPGrowth")
        .getOrCreate()
    )
    try:
        _run(spark)
    finally:
        spark.stop()


if __name__ == "__main__":
    main()
