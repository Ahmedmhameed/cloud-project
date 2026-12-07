<?php

namespace App\Jobs;

use App\Models\AnalyticsJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Process;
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
                $successMarker = base_path('../'.$successPath.'/_SUCCESS');

                if (is_file($successMarker) && ! unlink($successMarker)) {
                    throw new \RuntimeException('Unable to clear old Spark success marker: '.$successPath);
                }
            }

            $result = Process::env($environment)
                ->path(base_path('..'))
                ->timeout(900)
                ->run([
                    'spark-submit',
                    base_path('../spark-jobs/'.$script),
                ]);

            if ($result->successful()) {
                foreach ($successPaths as $successPath) {
                    if (! is_file(base_path('../'.$successPath.'/_SUCCESS'))) {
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

        if ($this->analyticsJob->task_type === 'clustering') {
            $outputPath = 'data/processed/clustering/customers_clustered';

            return [
                'customer_clustering.py',
                $outputPath,
                [
                    'INPUT_CLEAN_PATH' => $inputPath,
                    'OUTPUT_CUSTOMER_FEATURES_PATH' => 'data/processed/customer_features',
                    'OUTPUT_KMEANS_EVAL_PATH' => 'data/processed/clustering/k_selection_metrics',
                    'OUTPUT_CLUSTERED_PATH' => $outputPath,
                ],
                [
                    'data/processed/customer_features',
                    'data/processed/clustering/k_selection_metrics',
                    $outputPath,
                    $outputPath.'_summary',
                ],
            ];
        }

        if ($this->analyticsJob->task_type === 'fpgrowth') {
            $outputPath = 'data/processed/fpm/association_rules';
            $environment = [
                'INPUT_CLEAN_PATH' => $inputPath,
                'OUTPUT_FPGROWTH_RULES_PATH' => $outputPath,
                'OUTPUT_FPGROWTH_FREQ_PATH' => 'data/processed/fpm/frequent_itemsets',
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
                    'data/processed/fpm/frequent_itemsets',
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
