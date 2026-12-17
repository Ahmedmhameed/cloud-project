# Online Retail II — Distributed Analytics Project

A distributed data analytics project for the **Online Retail II** dataset. The project uses Apache Spark for data loading, cleaning, data-quality analysis, customer clustering, and market-basket analysis. A Laravel web application provides a simple interface for submitting Spark jobs and viewing their results.

> Developed as a university project for a Distributed and Cloud Systems course.

## What This Project Does

1. Loads the raw retail CSV/Parquet data.
2. Removes cancelled invoices, invalid quantities/prices, missing customer IDs, missing descriptions, and duplicate rows.
3. Calculates data-quality and descriptive measures.
4. Builds customer-level features and uses log transformation, scaling, and K-Means clustering.
5. Uses FP-Growth to find frequent product combinations and association rules.
6. Runs Spark tasks through Laravel's database queue and displays outputs in an Arabic RTL results page.

## Technologies

- **Apache Spark 3 / PySpark** — distributed data processing and machine learning
- **Python 3** — Spark job implementation
- **Java 17** — Spark runtime
- **Laravel 13** — web interface, database, queue, and job runner
- **PHP 8.4** — Laravel runtime
- **SQLite** — default local database
- **Vite, Node.js, and Tailwind CSS** — frontend assets

## Project Structure

```text
cloud-project/
├── data/
│   ├── online_retail_II.csv       # Raw source data
│   └── processed/                 # Spark inputs and generated outputs
├── spark-jobs/
│   ├── load_data.py               # CSV to Parquet loading
│   ├── clean_data.py              # Data cleaning
│   ├── data_measures.py           # Data-quality and summary measures
│   ├── customer_clustering.py     # Customer feature engineering and K-Means
│   ├── market_basket_fpgrowth.py # Frequent itemsets and association rules
│   └── converScript.py            # Optional Excel-to-CSV conversion
├── benchmarks/
│   ├── run_benchmark.sh           # Runs clustering with 1, 2, and 4 local cores
│   ├── results_clustering.csv     # Benchmark summary
│   └── raw/                       # Benchmark logs and outputs
└── web/                           # Laravel application
```

## Data Pipeline

```text
online_retail_II.csv
        │
        ▼
load_data.py
        │
        ▼
online_retail_II_loaded/ (Parquet)
        │
        ▼
clean_data.py
        │
        ▼
online_retail_II_cleaned/ (Parquet)
        ├──────── data_measures.py ──────── data/processed/measures/
        ├──────── customer_clustering.py ─ customer features, K-Means, clusters
        └──────── market_basket_fpgrowth.py ─ frequent itemsets, rules
```

## Prerequisites

Install the following on Linux:

- Java 17
- Apache Spark with `spark-submit` available in `PATH`
- Python 3.12 (or a compatible 3.x release)
- PHP 8.3 or newer
- Composer
- Node.js and npm
- SQLite support for PHP

This workspace also contains a project virtual environment at `spark-jobs/.venv`.

Check the commands:

```bash
java -version
spark-submit --version
python3 --version
php -v
composer --version
node --version
npm --version
```

## Installation

### 1. Clone and enter the project

```bash
git clone <repository-url> cloud-project
cd cloud-project
```

### 2. Create the Python environment

```bash
python3 -m venv spark-jobs/.venv
source spark-jobs/.venv/bin/activate
pip install pyspark pandas openpyxl
```

### 3. Set up Laravel

```bash
cd web
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
cd ..
```

The default SQLite database is configured in `.env.example`. Create an SQLite database file if Laravel reports that it does not exist:

```bash
touch web/database/database.sqlite
```

## Run the Spark Pipeline

Run all commands from the project root. Use the virtual environment explicitly so Spark workers use the required Python packages.

### 1. Load the CSV

```bash
spark-submit --master "local[*]" spark-jobs/load_data.py
```

The output is stored in `data/processed/online_retail_II_loaded/`.

### 2. Clean the loaded data

```bash
spark-submit --master "local[*]" spark-jobs/clean_data.py
```

The output is stored in `data/processed/online_retail_II_cleaned/`.

Cleaning removes:

- Rows with missing customer IDs or descriptions
- Cancelled invoices
- Rows with zero or negative quantity
- Rows with zero or negative price
- Complete duplicate rows

### 3. Generate data-quality measures

```bash
spark-submit --master "local[*]" spark-jobs/data_measures.py
```

Results are written to `data/processed/measures/`, including dataset shape, column types, missing values, distinct counts, quantity/price summaries, outliers, and duplicate counts.

### 4. Run customer clustering

```bash
spark-submit --master "local[*]" spark-jobs/customer_clustering.py
```

The clustering job:

- Excludes manual, postage, and bank-charge stock codes.
- Builds five features for each customer:
  - Number of invoices
  - Total quantity purchased
  - Average unit price
  - Total spending
  - Number of distinct products
- Applies `LOG1P`, feature assembly, and standardization.
- Tests $k=2$ through $k=8$.
- Compares WSSSE and silhouette score.
- Prefers the highest-silhouette result where the smallest cluster contains at least 5% of customers.

Outputs are written below `data/processed/clustering/` and `data/processed/customer_features/`.

### 5. Run FP-Growth market-basket analysis

```bash
export FPGROWTH_MIN_SUPPORT=0.015
export FPGROWTH_MIN_CONFIDENCE=0.35
export FPGROWTH_MAX_BASKET_SIZE=50
spark-submit --master "local[*]" spark-jobs/market_basket_fpgrowth.py
```

Results are written to:

- `data/processed/fpm/frequent_itemsets/`
- `data/processed/fpm/association_rules/`

## Run the Laravel Web Application

Open one terminal for the web server:

```bash
cd web
php artisan serve
```

Open a second terminal for the queue worker:

```bash
cd web
php artisan queue:work --tries=1 --timeout=960
```

If Laravel is using the default SQLite database, migrations must be applied first:

```bash
cd web
php artisan migrate
```

The web application exposes job results at:

```text
/analytics-jobs/{job-id}
```

The application stores analytics jobs in the `analytics_jobs` table and executes Spark jobs through `App\Jobs\RunSparkTask`. A completed job is considered valid only if Spark creates the required `_SUCCESS` markers.

## Run the Benchmark

The benchmark runs customer clustering at 1, 2, and 4 local Spark cores. Each configuration is executed three times.

```bash
chmod +x benchmarks/run_benchmark.sh
./benchmarks/run_benchmark.sh
```

The script requires:

- `bc` for timing calculations
- `spark-submit` in `PATH`
- `spark-jobs/.venv/bin/python`
- Processed clean data at `data/processed/online_retail_II_cleaned`

Results are saved in `benchmarks/results_clustering.csv`, and logs are saved as `benchmarks/raw/log_<cores>_<run>.txt`.

## Optional Excel Conversion

If the original Excel file is available as `data/online_retail_II.xlsx`, it can be converted to CSV:

```bash
python3 spark-jobs/converScript.py
```

This script combines all Excel worksheets and writes `online_retail_II.csv` in the project root.

## Output Format

Spark writes CSV outputs inside directories rather than as a single standalone file. Each result directory contains:

- `part-*.csv` — the actual data
- `_SUCCESS` — marker created after successful completion

The Laravel controller reads the first `part-*.csv` file and displays at most 200 rows.

## Useful Verification Commands

```bash
# Laravel routes
cd web && php artisan route:list

# Laravel tests
php artisan test

# Frontend production build
npm run build

# Check generated directories
ls data/processed/clustering
ls data/processed/fpm
ls data/processed/measures
```

## Common Problems

### `spark-submit: command not found`

Make sure Apache Spark is installed and the Spark `bin` directory is included in `PATH`.

### Python packages are missing

Activate the virtual environment or export its Python executable:

```bash
export PYSPARK_PYTHON="$PWD/spark-jobs/.venv/bin/python"
export PYSPARK_DRIVER_PYTHON="$PYSPARK_PYTHON"
```

### `Cannot locate clean dataset`

Run `load_data.py` and `clean_data.py` before clustering or FP-Growth.

### Laravel job remains in `queued` or `running`

Run a queue worker and confirm that `QUEUE_CONNECTION=database` in `web/.env`:

```bash
cd web
php artisan queue:work --tries=1 --timeout=960
```

### Spark output is incomplete

The Laravel job runner validates `_SUCCESS` files. Check the job's error message and the terminal running the queue worker for Spark logs.

## Learning Goals

This project demonstrates:

- Distributed data processing with Spark
- Parquet storage and partitioned CSV output
- Data cleaning and exploratory data analysis
- Feature engineering and K-Means clustering
- FP-Growth for association-rule mining
- Spark benchmarking across local core counts
- Laravel queue integration with Spark subprocesses
- Reading and presenting distributed job results in a web application
