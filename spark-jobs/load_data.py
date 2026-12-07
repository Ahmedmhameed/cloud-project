import os
from pyspark.sql import SparkSession
from pyspark.sql import functions as F
from pyspark.sql.types import LongType


def main() -> None:
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-LoadData")
        .getOrCreate()
    )

    input_path = os.getenv("INPUT_CSV_PATH", "data/online_retail_II.csv")
    output_path = os.getenv("OUTPUT_PARQUET_PATH", "data/processed/online_retail_II_loaded")

    # قراءة ملف CSV مع تخمين الأنواع، ومعالجة علامات الاقتباس المزدوجة والأسطر المتعددة
    df = (
        spark.read
        .option("header", "true")
        .option("inferSchema", "true")
        .option("multiLine", "true")
        .option("quote", '"')
        .option("escape", '"')
        .csv(input_path)
    )

    # إزالة المسافات الزائدة من الأعمدة النصية (مع الحفاظ على القيم الفارغة كما هي)
    string_cols = ["Invoice", "StockCode", "Description", "Country"]
    for col_name in string_cols:
        if col_name in df.columns:
            df = df.withColumn(
                col_name,
                F.when(F.col(col_name).isNotNull(), F.trim(F.col(col_name))).otherwise(F.col(col_name)),
            )

    # تحويل InvoiceDate من صيغة ISO النصية إلى Timestamp
    if "InvoiceDate" in df.columns:
        df = df.withColumn("InvoiceDate", F.to_timestamp(F.col("InvoiceDate")))

    # تحويل Customer ID من رقم عشري (مثل 13085.0) إلى عدد صحيح بعد إزالة القيم الفارغة
    if "Customer ID" in df.columns:
        df = df.withColumn(
            "Customer ID",
            F.when(
                F.col("Customer ID").isNotNull(),
                F.col("Customer ID").cast("double").cast(LongType()),
            ).otherwise(F.lit(None).cast(LongType())),
        )

    # عمود مساعد لتحديد الفواتير الملغاة (التي تبدأ بحرف C) دون حذفها في مرحلة التحميل الأولية
    if "Invoice" in df.columns:
        df = df.withColumn("is_cancelled", F.col("Invoice").startswith("C"))

    print("=== Schema ===")
    df.printSchema()

    print(f"=== Total Rows: {df.count()} ===")
    df.show(10, truncate=False)

    # حفظ النسخة المبدئية بصيغة Parquet لتسريع المراحل اللاحقة
    df.write.mode("overwrite").parquet(output_path)
    print(f"Saved loaded dataset to: {output_path}")

    spark.stop()


if __name__ == "__main__":
    main()
