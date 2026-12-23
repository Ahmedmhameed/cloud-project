<?php

namespace App\Jobs;

use App\Models\AnalyticsJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RunSparkTask implements ShouldQueue
{
    use Queueable;

    public int $timeout = 960;

    public int $tries = 1;

    public function __construct(public AnalyticsJob $analyticsJob) {}

    public function handle(): void
    {
        $this->analyticsJob->update([
            'status' => 'running',
            'started_at' => now(),
            'finished_at' => null,
            'output_path' => null,
            'error_message' => null,
        ]);

        try {
            [$script, $outputPath, $environment, $successPaths] = $this->taskConfiguration();

          foreach ($successPaths as $successPath) {
    $successMarker = ltrim(parse_url($successPath, PHP_URL_PATH), '/').'/_SUCCESS';

    if (Storage::disk('s3')->exists($successMarker)) {
        throw new \RuntimeException('Spark output already exists: '.$successPath);
    }
}

            $result = Process::env($environment)
                ->path(base_path('..'))
                ->timeout(900)
                ->run([
                    '/opt/spark/bin/spark-submit',
                    '--master', 'spark://172.31.40.183:7077',
                    '--deploy-mode', 'client',
                    '--driver-memory', '1g',
                    '--executor-memory', '1g',
                    '--total-executor-cores', '2',
                    base_path('../spark-jobs/'.$script),
                ]);
if ($result->successful()) {
    foreach ($successPaths as $successPath) {
        $successMarker = ltrim(parse_url($successPath, PHP_URL_PATH), '/').'/_SUCCESS';

        if (! Storage::disk('s3')->exists($successMarker)) {
                        $this->markFailed('Spark output is incomplete; missing _SUCCESS in '.$successPath);

                        return;
                    }
                }

                $this->analyticsJob->update([
                    'status' => 'completed',
                    'finished_at' => now(),
                    'output_path' => $outputPath,
                    'error_message' => null,
                ]);

                return;
            }

            $this->markFailed($result->errorOutput());
        } catch (Throwable $exception) {
            $this->markFailed($exception->getMessage());
        }
    }

    private function taskConfiguration(): array
    {
        $inputPath = $this->analyticsJob->dataset_path;
        $params = $this->analyticsJob->params ?? [];
        $bucket = config('filesystems.disks.s3.bucket');

$jobPath = 's3a://'.$bucket.'/processed/jobs/'.$this->analyticsJob->id;

        if ($this->analyticsJob->task_type === 'clustering') {
            $outputPath = $jobPath.'/customers_clustered';

            return [
                'customer_clustering.py',
                $outputPath,
                [
                    'INPUT_CLEAN_PATH' => $inputPath,
                    'OUTPUT_CUSTOMER_FEATURES_PATH' => $jobPath.'/customer_features',
                    'OUTPUT_KMEANS_EVAL_PATH' => $jobPath.'/k_selection_metrics',
                    'OUTPUT_CLUSTERED_PATH' => $outputPath,
                ],
                [
                    $jobPath.'/customer_features',
                    $jobPath.'/k_selection_metrics',
                    $outputPath,
                    $outputPath.'_summary',
                ],
            ];
        }

        if ($this->analyticsJob->task_type === 'fpgrowth') {
            $outputPath = 	$jobPath.'/association_rules';
            $environment = [
                'INPUT_CLEAN_PATH' => $inputPath,
                'OUTPUT_FPGROWTH_RULES_PATH' => $outputPath,
                'OUTPUT_FPGROWTH_FREQ_PATH' => $jobPath.'/frequent_itemsets',
            ];

            foreach ([
                'min_support' => 'FPGROWTH_MIN_SUPPORT',
                'min_confidence' => 'FPGROWTH_MIN_CONFIDENCE',
                'max_basket_size' => 'FPGROWTH_MAX_BASKET_SIZE',
            ] as $parameter => $variable) {
                if (array_key_exists($parameter, $params)) {
                    $environment[$variable] = (string) $params[$parameter];
                }
            }

            return [
                'market_basket_fpgrowth.py',
                $outputPath,
                $environment,
                [
                    $outputPath,
                    $jobPath.'/frequent_itemsets',
                ],
            ];
        }
                if ($this->analyticsJob->task_type === 'regression') {
            $outputPath = $jobPath.'/predictions';

            return [
                'customer_spend_regression.py',
                $outputPath,
                [
                    'INPUT_CLEAN_PATH' => $inputPath,
                    'OUTPUT_REGRESSION_METRICS_PATH' => $jobPath.'/metrics',
                    'OUTPUT_REGRESSION_PREDICTIONS_PATH' => $outputPath,
                ],
                [
                    $jobPath.'/metrics',
                    $outputPath,
                ],
            ];
        }

                if ($this->analyticsJob->task_type === 'classification') {
            $outputPath = $jobPath.'/predictions';

            return [
                'customer_return_classification.py',
                $outputPath,
                [
                    'INPUT_CLEAN_PATH' => $inputPath,
                    'OUTPUT_CLASSIFICATION_METRICS_PATH' => $jobPath.'/metrics',
                    'OUTPUT_CLASSIFICATION_PREDICTIONS_PATH' => $outputPath,
                    'OUTPUT_CLASSIFICATION_CONFUSION_PATH' => $jobPath.'/confusion_matrix',
                ],
                [
                    $jobPath.'/metrics',
                    $outputPath,
                    $jobPath.'/confusion_matrix',
                ],
            ];
        }
        
        throw new \InvalidArgumentException('Unsupported analytics task type.');
    }

    private function markFailed(string $errorMessage): void
    {
        $this->analyticsJob->update([
            'status' => 'failed',
            'finished_at' => now(),
            'output_path' => null,
            'error_message' => $errorMessage,
        ]);
    }
}
