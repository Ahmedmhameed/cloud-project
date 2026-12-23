import os
from pyspark.sql import SparkSession
from pyspark.sql import functions as F


def main() -> None:
    spark = (
        SparkSession.builder
        .appName("OnlineRetailII-LoadData")
        .getOrCreate()
    )

    try:
        input_path = os.getenv(
            "INPUT_PATH",
            os.getenv("INPUT_CSV_PATH", "data/online_retail_II.csv")
        )

        input_format = os.getenv("INPUT_FORMAT", "csv").lower()

        output_path = os.getenv(
            "OUTPUT_PARQUET_PATH",
            "data/processed/online_retail_II_loaded"
        )

        if input_format == "csv":
            df = (
                spark.read
                .option("header", "true")
                .option("inferSchema", "false")
                .option("multiLine", "true")
                .option("quote", '"')
                .option("escape", '"')
                .option("mode", "FAILFAST")
                .csv(input_path)
            )

        elif input_format == "json":
            df = (
                spark.read
                .option(
                    "multiLine",
                    os.getenv("INPUT_JSON_MULTILINE", "false")
                )
                .option("mode", "FAILFAST")
                .json(input_path)
            )

        elif input_format == "parquet":
            df = spark.read.parquet(input_path)

        else:
            raise ValueError(
                f"Unsupported file format: {input_format}"
            )

        required_columns = [
            "Invoice",
            "StockCode",
            "Description",
            "Quantity",
            "InvoiceDate",
            "Price",
            "Customer ID",
            "Country",
        ]

        missing_columns = [
            col for col in required_columns
            if col not in df.columns
        ]

        if missing_columns:
            raise ValueError(
                "Missing required columns: "
                + ", ".join(missing_columns)
            )

        df = df.select(*required_columns)

        string_cols = [
            "Invoice",
            "StockCode",
            "Description",
            "Country",
        ]

        for col_name in string_cols:
            df = df.withColumn(
                col_name,
                F.trim(F.col(col_name).cast("string"))
            )

        df = df.withColumn(
            "Quantity",
            F.expr("try_cast(`Quantity` as double)")
        )

        df = df.withColumn(
            "Price",
            F.expr("try_cast(`Price` as double)")
        )

        df = df.withColumn(
            "InvoiceDate",
            F.expr("try_cast(`InvoiceDate` as timestamp)")
        )

        df = df.withColumn(
            "Customer ID",
            F.expr(
                "try_cast(try_cast(`Customer ID` as double) as bigint)"
            )
        )

        df = df.withColumn(
            "is_cancelled",
            F.upper(F.col("Invoice")).startswith("C")
        )

        total_rows = df.count()

        if total_rows == 0:
            raise ValueError("The uploaded dataset is empty.")

        print("=== Dataset Format ===")
        print(input_format)

        print("=== Schema ===")
        df.printSchema()

        print(f"=== Total Rows: {total_rows} ===")

        df.show(10, truncate=False)

        df.write.mode("overwrite").parquet(output_path)

        print(f"Saved loaded dataset to: {output_path}")

    finally:
        spark.stop()


if __name__ == "__main__":
    main()