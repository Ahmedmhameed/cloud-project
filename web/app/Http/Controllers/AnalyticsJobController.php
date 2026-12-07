<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsJob;

class AnalyticsJobController extends Controller
{
    private const MAX_ROWS = 200;

    private const COLUMN_LABELS = [
        'k' => 'عدد العناقيد',
        'wssse' => 'مجموع مربعات المسافات داخل العناقيد',
        'silhouette' => 'معامل التماسك (Silhouette)',
        'min_cluster_size' => 'حجم أصغر عنقود',
        'min_cluster_pct' => 'نسبة أصغر عنقود',
        'cluster' => 'رقم العنقود',
        'customer_count' => 'عدد العملاء',
        'customer_pct' => 'نسبة العملاء',
        'avg_invoices' => 'متوسط عدد الفواتير',
        'avg_total_quantity' => 'متوسط الكمية الإجمالية',
        'avg_unit_price' => 'متوسط سعر الوحدة',
        'avg_total_spend' => 'متوسط الإنفاق الإجمالي',
        'avg_distinct_products' => 'متوسط المنتجات المختلفة',
        'antecedent' => 'المنتجات السابقة',
        'consequent' => 'المنتجات اللاحقة',
        'support' => 'الدعم',
        'confidence' => 'الثقة',
        'support_x_confidence' => 'الدعم × الثقة',
        'lift' => 'قوة الارتباط',
        'items_str' => 'المنتجات',
        'freq' => 'التكرار',
    ];

    private const OUTPUTS = [
        'clustering' => [
            ['key' => 'metrics', 'title' => 'مؤشرات اختيار عدد العناقيد', 'path' => 'data/processed/clustering/k_selection_metrics'],
            ['key' => 'summary', 'title' => 'ملخص عناقيد العملاء', 'path' => 'data/processed/clustering/customers_clustered_summary'],
        ],
        'fpgrowth' => [
            ['key' => 'rules', 'title' => 'قواعد الارتباط', 'path' => 'data/processed/fpm/association_rules'],
            ['key' => 'itemsets', 'title' => 'مجموعات المنتجات المتكررة', 'path' => 'data/processed/fpm/frequent_itemsets'],
        ],
    ];

    public function show(AnalyticsJob $job)
    {
        if ($job->status !== 'completed') {
            return view('analytics-jobs.show', [
                'job' => $job,
                'tables' => [],
                'isCompleted' => false,
            ]);
        }

        $outputs = self::OUTPUTS[$job->task_type] ?? [];
        $tables = array_map(function (array $output) {
            $table = $this->readOutputTable($output);

            if (isset($table['rows']) && $output['key'] === 'metrics') {
                $table['selectedRowIndex'] = $this->selectedKRow($table['originalHeaders'], $table['rows']);
            }

            if (isset($table['rows']) && $output['key'] === 'summary') {
                $clusterIndex = array_search('cluster', $table['originalHeaders'], true);
                $table['clusterLabels'] = array_map(
                    fn (array $row) => $this->clusterLabel($row[$clusterIndex] ?? ''),
                    $table['rows'],
                );
                $table['clusterColumnIndex'] = $clusterIndex === false ? null : $clusterIndex;
            }

            return $table;
        }, $outputs);

        if ($tables === []) {
            $tables[] = [
                'title' => 'النتائج',
                'message' => 'لا توجد مخرجات معرفة لهذا النوع من المهام.',
            ];
        }

        return view('analytics-jobs.show', [
            'job' => $job,
            'tables' => $tables,
            'isCompleted' => true,
        ]);
    }

    private function readOutputTable(array $output): array
    {
        $directory = base_path('../'.$output['path']);

        if (! is_file($directory.'/_SUCCESS')) {
            return [
                'title' => $output['title'],
                'message' => 'النتائج غير متاحة: لا توجد علامة _SUCCESS في مجلد المخرجات. ربما لم تُنشأ هذه النتائج أو لم يكتمل توليدها.',
            ];
        }

        $files = glob($directory.'/part-*.csv');

        if ($files === false || $files === []) {
            return [
                'title' => $output['title'],
                'message' => 'النتائج غير متاحة: لم يُعثر على ملف CSV. ربما استُبدلت مخرجات هذا السجل الأقدم.',
            ];
        }

        $handle = fopen($files[0], 'r');

        if ($handle === false) {
            return [
                'title' => $output['title'],
                'message' => 'النتائج غير متاحة: تعذر فتح ملف CSV.',
            ];
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');

            if ($headers === false) {
                return [
                    'title' => $output['title'],
                    'message' => 'النتائج غير متاحة: ملف CSV فارغ.',
                ];
            }

            $rows = [];
            $truncated = false;

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }

                if (count($rows) === self::MAX_ROWS) {
                    $truncated = true;
                    break;
                }

                $rows[] = $row;
            }

            $displayRows = array_map(
                fn (array $row) => array_map(
                    fn (string $header, int $index) => $this->formatValue($header, $row[$index] ?? ''),
                    $headers,
                    array_keys($headers),
                ),
                $rows,
            );

            return [
                'title' => $output['title'],
                'headers' => array_map(
                    fn (string $header) => [
                        'original' => $header,
                        'label' => self::COLUMN_LABELS[$header] ?? $header,
                    ],
                    $headers,
                ),
                'originalHeaders' => $headers,
                'rows' => $displayRows,
                'truncated' => $truncated,
            ];
        } finally {
            fclose($handle);
        }
    }

    private function selectedKRow(array $headers, array $rows): ?int
    {
        $kIndex = array_search('k', $headers, true);
        $silhouetteIndex = array_search('silhouette', $headers, true);
        $minClusterPctIndex = array_search('min_cluster_pct', $headers, true);

        if ($kIndex === false || $silhouetteIndex === false || $minClusterPctIndex === false) {
            return null;
        }

        $validRows = array_filter(
            $rows,
            fn (array $row) => (float) ($row[$minClusterPctIndex] ?? 0) >= 5.0,
        );
        $candidateRows = $validRows !== [] ? $validRows : $rows;
        $selectedIndex = null;
        $bestSilhouette = -INF;

        foreach ($candidateRows as $index => $row) {
            $silhouette = (float) ($row[$silhouetteIndex] ?? -INF);

            if ($silhouette > $bestSilhouette) {
                $bestSilhouette = $silhouette;
                $selectedIndex = $index;
            }
        }

        return $selectedIndex;
    }

    private function clusterLabel(string $cluster): string
    {
        return match ($cluster) {
            '0' => 'عملاء عاديون',
            '1' => 'عملاء جملة',
            default => 'عنقود '.$cluster,
        };
    }

    private function formatValue(string $header, string $value): string
    {
        if (! is_numeric($value)) {
            return $value;
        }

        if ($header === 'wssse') {
            return number_format((float) $value, 2, '.', ',');
        }

        if (in_array($header, ['min_cluster_pct', 'customer_pct'], true)) {
            return number_format((float) $value, 2, '.', ',').'٪';
        }

        return $value;
    }
}
