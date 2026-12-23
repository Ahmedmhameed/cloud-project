#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

WORKERS="${1:-1}"
CAMPAIGN="${2:-retail-v1}"

case "$WORKERS" in
    1|2|4|8) ;;
    *)
        echo "Usage: $0 {1|2|4|8} [campaign]"
        exit 1
        ;;
esac

if [[ ! "$CAMPAIGN" =~ ^[a-zA-Z0-9_-]+$ ]]; then
    echo "Invalid campaign name"
    exit 1
fi

CORES=$((WORKERS * 2))
RUNS=3

MASTER="spark://172.31.40.183:7077"
SPARK_SUBMIT="/opt/spark/bin/spark-submit"

BUCKET="spark-retail-yehea-2026"

export INPUT_CLEAN_PATH="s3a://$BUCKET/processed/online_retail_II_cleaned"



export FPGROWTH_MIN_SUPPORT="0.015"
export FPGROWTH_MIN_CONFIDENCE="0.35"
export FPGROWTH_MAX_BASKET_SIZE="50"

RESULT_DIR="$ROOT/benchmarks/results/$CAMPAIGN/${WORKERS}-workers"
RESULTS="$RESULT_DIR/results.csv"

if [[ -e "$RESULT_DIR" ]]; then
    echo "Results directory already exists: $RESULT_DIR"
    echo "Use a new campaign to avoid overwriting results."
    exit 1
fi

mkdir -p "$RESULT_DIR"

echo "task,workers,cores,run,seconds,exit_code,status" > "$RESULTS"

echo "========================================"
echo "Spark Distributed Benchmark"
echo "Workers: $WORKERS"
echo "Executor cores: $CORES"
echo "Runs per task: $RUNS"
echo "========================================"

for task in clustering fpgrowth; do

    for run in $(seq 1 "$RUNS"); do

        PREFIX="processed/benchmarks/$CAMPAIGN/${WORKERS}-workers/$task/run-$run"

        S3_PATH="s3a://$BUCKET/$PREFIX"

        LOG="$RESULT_DIR/${task}_run_${run}.log"

        if [[ "$task" == "clustering" ]]; then

            SCRIPT="spark-jobs/customer_clustering.py"

            export OUTPUT_CUSTOMER_FEATURES_PATH="$S3_PATH/customer_features"
            export OUTPUT_KMEANS_EVAL_PATH="$S3_PATH/k_selection_metrics"
            export OUTPUT_CLUSTERED_PATH="$S3_PATH/customers_clustered"

            OUTPUTS=(
                "customer_features"
                "k_selection_metrics"
                "customers_clustered"
                "customers_clustered_summary"
            )

        else

            SCRIPT="spark-jobs/market_basket_fpgrowth.py"

            export OUTPUT_FPGROWTH_RULES_PATH="$S3_PATH/association_rules"
            export OUTPUT_FPGROWTH_FREQ_PATH="$S3_PATH/frequent_itemsets"

            OUTPUTS=(
                "association_rules"
                "frequent_itemsets"
            )

        fi

        echo "Starting: $task | workers=$WORKERS | run=$run"

        start=$(date +%s%N)

        if "$SPARK_SUBMIT" \
            --master "$MASTER" \
            --deploy-mode client \
            --driver-memory 1g \
            --executor-memory 1g \
            --executor-cores 2 \
            --total-executor-cores "$CORES" \
            --conf spark.dynamicAllocation.enabled=false \
            --conf spark.sql.shuffle.partitions=200 \
            --conf spark.default.parallelism=32 \
            "$SCRIPT" > "$LOG" 2>&1
        then
            code=0
        else
            code=$?
        fi

        end=$(date +%s%N)

        seconds=$(awk -v a="$start" -v b="$end" \
            'BEGIN {printf "%.3f", (b-a)/1000000000}')

        status="completed"

        if [[ "$code" -ne 0 ]]; then
            status="failed"
        else
            for output in "${OUTPUTS[@]}"; do

                if ! aws s3api head-object \
                    --bucket "$BUCKET" \
                    --key "$PREFIX/$output/_SUCCESS" \
                    > /dev/null 2>&1
                then
                    status="missing_output"
                    break
                fi

            done
        fi

        echo "$task,$WORKERS,$CORES,$run,$seconds,$code,$status" >> "$RESULTS"

        echo "Finished: $task | run=$run | seconds=$seconds | status=$status"

        if [[ "$status" != "completed" ]]; then
            echo "Benchmark stopped. Check log: $LOG"
            exit 1
        fi

    done

done

echo "========================================"
echo "Benchmark completed successfully."
echo "Results: $RESULTS"
echo "========================================"

cat "$RESULTS"