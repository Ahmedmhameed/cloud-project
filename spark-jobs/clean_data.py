import os
from pyspark.sql import SparkSession
from pyspark.sql import functions as F


def main() -> None:
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-CleanData")
        .getOrCreate()
    )

    input_path = os.getenv("INPUT_PARQUET_PATH", "data/processed/online_retail_II_loaded")
    output_path = os.getenv("OUTPUT_CLEAN_PATH", "data/processed/online_retail_II_cleaned")

    df = spark.read.parquet(input_path)
    total_before = df.count()

    if total_before == 0:
        spark.stop()
        raise ValueError("The loaded dataset is empty.")

    # 1. حساب عدد القيم الناقصة والشاذة قبل التنظيف في تمريرة واحدة (Single Pass)
    stats = df.agg(
        F.sum(F.when(F.col("Customer ID").isNull(), 1).otherwise(0)).alias("missing_customer_id"),
        F.sum(
            F.when(
                F.col("Description").isNull() | (F.trim(F.col("Description")) == ""),
                1,
            ).otherwise(0)
        ).alias("missing_description"),
        F.sum(F.when(F.col("Quantity") < 0, 1).otherwise(0)).alias("negative_quantity"),
        F.sum(F.when(F.col("Price") == 0, 1).otherwise(0)).alias("zero_price"),
        F.sum(F.when(F.col("Price") < 0, 1).otherwise(0)).alias("negative_price"),
        F.sum(
            F.when((F.col("Quantity") < 0) | (F.col("Price") == 0), 1).otherwise(0)
        ).alias("neg_qty_or_zero_price"),
        F.sum(F.when(F.col("is_cancelled") == True, 1).otherwise(0)).alias("cancelled_invoices"),
    ).collect()[0]

    print("=== تقرير جودة البيانات قبل التنظيف ===")
    print(f"إجمالي الصفوف المحمّلة: {total_before:,}")
    print(f"- القيم الناقصة في Customer ID: {stats['missing_customer_id']:,}")
    print(f"- القيم الناقصة في Description: {stats['missing_description']:,}")
    print(f"- الصفوف التي Quantity فيها سالب (< 0): {stats['negative_quantity']:,}")
    print(f"- الصفوف التي Price فيها صفر (== 0): {stats['zero_price']:,}")
    print(f"- الصفوف التي Price فيها سالب (< 0): {stats['negative_price']:,}")
    print(f"- الصفوف التي Quantity < 0 أو Price == 0 (معاً): {stats['neg_qty_or_zero_price']:,}")
    print(f"- الفواتير الملغاة (تبدأ بحرف C): {stats['cancelled_invoices']:,}")

    # 2. تنفيذ التنظيف مرة واحدة:
    # - استبعاد الصفوف التي ينقصها Customer ID أو Description
    # - استبعاد الفواتير الملغاة
    # - الاحتفاظ فقط بالكميات الموجبة (> 0) والأسعار الموجبة (> 0)
    # - إزالة التكرارات التامة إن وجدت
    df_clean = (
        df.filter(F.col("Customer ID").isNotNull())
        .filter(F.col("Description").isNotNull() & (F.trim(F.col("Description")) != ""))
        .filter(~F.col("is_cancelled"))
        .filter((F.col("Quantity") > 0) & (F.col("Price") > 0))
        .dropDuplicates()
    )

    total_after = df_clean.count()

    if total_after == 0:
        spark.stop()
        raise ValueError("No valid rows remain after cleaning.")
    removed_rows = total_before - total_after

    print("\n=== ملخص ما بعد التنظيف ===")
    print(f"إجمالي الصفوف النظيفة: {total_after:,}")
    print(f"عدد الصفوف المستبعدة: {removed_rows:,} ({(removed_rows / total_before) * 100:.2f}%)")

    # 3. حفظ الملف النظيف بصيغة Parquet لحساب المقاييس الخمسة لاحقاً
    df_clean.write.mode("overwrite").parquet(output_path)
    print(f"\nتم حفظ البيانات النظيفة في: {output_path}")

    spark.stop()


if __name__ == "__main__":
    main()