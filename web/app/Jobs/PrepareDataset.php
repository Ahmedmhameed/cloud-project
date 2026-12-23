<?php

namespace App\Jobs;

use App\Models\Dataset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PrepareDataset implements ShouldQueue
{
    use Queueable;

    public int $timeout = 960;
    public int $tries = 1;
    public bool $failOnTimeout = true;

    public function __construct(
        public int $datasetId,
        public bool $jsonMultiline = false
    ) {}

    public function handle(): void
    {
        $dataset = Dataset::findOrFail($this->datasetId);

        if ($dataset->status !== 'processing') {
            return;
        }

        $bucket = config('filesystems.disks.s3.bucket');

        if (! $bucket) {
            throw new RuntimeException('S3 bucket is not configured.');
        }

        $disk = Storage::disk('s3');

        if (! $disk->exists($dataset->s3_key)) {
            throw new RuntimeException('Input dataset does not exist.');
        }

        $prefix = 'processed/datasets/'.$dataset->id;

        $inputPath = 's3a://'.$bucket.'/'.$dataset->s3_key;
        $loadedPath = 's3a://'.$bucket.'/'.$prefix.'/loaded';
        $cleanedPath = 's3a://'.$bucket.'/'.$prefix.'/cleaned';
        $measuresPath = 's3a://'.$bucket.'/'.$prefix.'/measures';

        // Stage 1: Load Dataset
        $this->runStage(
            'load_data.py',
            [
                'INPUT_PATH' => $inputPath,
                'INPUT_FORMAT' => $dataset->format,
                'INPUT_JSON_MULTILINE' =>
                    $this->jsonMultiline ? 'true' : 'false',
                'OUTPUT_PARQUET_PATH' => $loadedPath,
            ],
            [
                $prefix.'/loaded',
            ]
        );

        // Stage 2: Clean Dataset
        $this->runStage(
            'clean_data.py',
            [
                'INPUT_PARQUET_PATH' => $loadedPath,
                'OUTPUT_CLEAN_PATH' => $cleanedPath,
            ],
            [
                $prefix.'/cleaned',
            ]
        );

        // Stage 3: Data Measures
        $this->runStage(
            'data_measures.py',
            [
                'INPUT_RAW_PATH' => $loadedPath,
                'INPUT_CLEAN_PATH' => $cleanedPath,
                'OUTPUT_MEASURES_PATH' => $measuresPath,
            ],
            [
                $prefix.'/measures/dataset_shape',
                $prefix.'/measures/column_types',
                $prefix.'/measures/missing_percentage_comparison',
                $prefix.'/measures/distinct_counts',
                $prefix.'/measures/quantity_price_summary',
                $prefix.'/measures/outliers_check',
                $prefix.'/measures/duplicates_check',
            ]
        );

        $dataset->update([
            'status' => 'ready',
            'cleaned_s3_key' => $prefix.'/cleaned',
        ]);
    }

    private function runStage(
        string $script,
        array $environment,
        array $outputs
    ): void {
        $result = Process::env($environment)
            ->path(base_path('..'))
            ->timeout(280)
            ->run([
                '/opt/spark/bin/spark-submit',
                '--master', 'spark://172.31.40.183:7077',
                '--deploy-mode', 'client',
                '--driver-memory', '1g',
                '--executor-memory', '1g',
                '--total-executor-cores', '2',
                base_path('../spark-jobs/'.$script),
            ]);

        if (! $result->successful()) {
            throw new RuntimeException(
                $script.' failed: '.
                substr($result->errorOutput(), -4000)
            );
        }

        $disk = Storage::disk('s3');

        foreach ($outputs as $output) {
            if (! $disk->exists($output.'/_SUCCESS')) {
                throw new RuntimeException(
                    'Missing _SUCCESS: '.$output
                );
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        Dataset::whereKey($this->datasetId)
            ->where('status', 'processing')
            ->update([
                'status' => 'failed',
                'cleaned_s3_key' => null,
            ]);
    }
}