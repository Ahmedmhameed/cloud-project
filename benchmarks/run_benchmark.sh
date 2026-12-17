#!/usr/bin/env bash
set -u

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

RAW_DIR="benchmarks/raw"
RESULTS="benchmarks/results_clustering.csv"
mkdir -p "$RAW_DIR"

export PYSPARK_PYTHON="$ROOT/spark-jobs/.venv/bin/python"
export PYSPARK_DRIVER_PYTHON="$PYSPARK_PYTHON"
export INPUT_CLEAN_PATH="data/processed/online_retail_II_cleaned"
export OUTPUT_CUSTOMER_FEATURES_PATH="$RAW_DIR/customer_features"
export OUTPUT_KMEANS_EVAL_PATH="$RAW_DIR/k_selection_metrics"
export OUTPUT_CLUSTERED_PATH="$RAW_DIR/customers_clustered"

echo "cores,run,seconds,exit_code" > "$RESULTS"

for cores in 1 2 4; do
  for run in 1 2 3; do
    start=$(date +%s.%N)
    spark-submit --master "local[$cores]" --driver-memory 2g \
      spark-jobs/customer_clustering.py > "$RAW_DIR/log_${cores}_${run}.txt" 2>&1
    code=$?
    end=$(date +%s.%N)
    secs=$(echo "$end - $start" | bc)
    echo "$cores,$run,$secs,$code" >> "$RESULTS"
    echo "done: cores=$cores run=$run time=${secs}s exit=$code"
  done
done
