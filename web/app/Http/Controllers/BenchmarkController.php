<?php

namespace App\Http\Controllers;

class BenchmarkController extends Controller
{
    public function index()
    {
        $workers = [1, 2, 4, 8];

        $tasks = [
            'clustering' => 'K-Means Clustering',
            'fpgrowth' => 'FP-Growth',
        ];

        $averages = [];
        $runs = [];

        foreach ($workers as $workerCount) {
            $file = base_path(
                "../benchmarks/results/retail-v2/{$workerCount}-workers/results.csv"
            );

            if (! is_readable($file)) {
                continue;
            }

            $handle = fopen($file, 'r');

            if ($handle === false) {
                continue;
            }

            $records = [];

            fgetcsv($handle, 0, ',', '"', '');

            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if (count($row) !== 7) {
                    continue;
                }

                [$task, $count, $cores, $run, $seconds, $exitCode, $status] = $row;

                if (! isset($tasks[$task])) {
                    continue;
                }

                if (
                    (int) $count !== $workerCount ||
                    (int) $cores !== $workerCount * 2 ||
                    ! in_array($run, ['1', '2', '3'], true) ||
                    ! is_numeric($seconds) ||
                    ! is_finite((float) $seconds) ||
                    (float) $seconds <= 0 ||
                    $exitCode !== '0' ||
                    $status !== 'completed'
                ) {
                    continue;
                }

                $records[$task][(int) $run] = (float) $seconds;
            }

            fclose($handle);

            foreach ($records as $task => $times) {
                ksort($times);

                $runs[$task][$workerCount] = $times;

                if (count($times) === 3) {
                    $averages[$task][$workerCount] =
                        array_sum($times) / count($times);
                }
            }
        }

        $results = [];

        foreach ($tasks as $task => $title) {
            $baseline = $averages[$task][1] ?? null;

            foreach ($workers as $workerCount) {
                $average = $averages[$task][$workerCount] ?? null;

                $speedup = $baseline !== null && $average !== null
                    ? $baseline / $average
                    : null;

                $efficiency = $speedup !== null
                    ? ($speedup / $workerCount) * 100
                    : null;

                $results[$task][] = [
                    'workers' => $workerCount,
                    'cores' => $workerCount * 2,
                    'runs' => $runs[$task][$workerCount] ?? [],
                    'average' => $average,
                    'speedup' => $speedup,
                    'efficiency' => $efficiency,
                ];
            }
        }

        $completedRuns = 0;

        foreach ($runs as $taskRuns) {
            foreach ($taskRuns as $workerRuns) {
                $completedRuns += count($workerRuns);
            }
        }

        return view('benchmarks.index', [
            'tasks' => $tasks,
            'results' => $results,
            'completedRuns' => $completedRuns,
        ]);
    }
}