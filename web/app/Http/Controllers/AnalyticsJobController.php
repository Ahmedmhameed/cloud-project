<?php

namespace App\Http\Controllers;


use App\Models\AnalyticsJob;
use Illuminate\Support\Facades\Storage;
use App\Jobs\RunSparkTask;
use App\Models\Dataset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsJobController extends Controller
{
    private const MAX_ROWS = 200;

    private const COLUMN_LABELS = [
                'recency_days' => 'عدد الأيام منذ آخر عملية شراء',
        'actual_class' => 'التصنيف الفعلي',
        'predicted_class' => 'التصنيف المتوقع',
        'return_probability' => 'احتمالية العودة للشراء',
                'metric' => 'المؤشر',
        'value' => 'القيمة',
        'invoice_count' => 'عدد الفواتير',
        'total_quantity' => 'إجمالي الكميات',
        'avg_price' => 'متوسط السعر',
        'total_spend' => 'الإنفاق السابق',
        'distinct_products' => 'عدد المنتجات المختلفة',
        'actual_spend' => 'الإنفاق الفعلي',
        'predicted_spend' => 'الإنفاق المتوقع',
        'absolute_error' => 'الخطأ المطلق',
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
                'classification' => [
            [
                'key' => 'metrics',
                'title' => 'مؤشرات تقييم نموذج التصنيف',
                'path' => 'metrics',
            ],
            [
                'key' => 'predictions',
                'title' => 'توقعات عودة العملاء للشراء',
                'path' => 'predictions',
            ],
            [
                'key' => 'confusion',
                'title' => 'مصفوفة الالتباس - Confusion Matrix',
                'path' => 'confusion_matrix',
            ],
        ],
                'regression' => [
            [
                'key' => 'metrics',
                'title' => 'مؤشرات تقييم نموذج التنبؤ',
                'path' => 'metrics',
            ],
            [
                'key' => 'predictions',
                'title' => 'توقعات إنفاق العملاء',
                'path' => 'predictions',
            ],
        ],
        'clustering' => [
            ['key' => 'metrics', 'title' => 'مؤشرات اختيار عدد العناقيد', 'path' => 'k_selection_metrics'],
            ['key' => 'summary', 'title' => 'ملخص عناقيد العملاء', 'path' => 'customers_clustered_summary'],
        ],
        'fpgrowth' => [
            ['key' => 'rules', 'title' => 'قواعد الارتباط', 'path' => 'association_rules'],
            ['key' => 'itemsets', 'title' => 'مجموعات المنتجات المتكررة', 'path' => 'frequent_itemsets'],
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
        $tables = array_map(function (array $output) use ($job) {
    $output['path'] = 'processed/jobs/'.$job->id.'/'.$output['path'];

    $table = $this->readOutputTable($output);
$table['key'] = $output['key'];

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
public function download(AnalyticsJob $job, string $outputKey)
{
    abort_unless(
        $job->status === 'completed',
        409,
        'Analytics job is not completed.'
    );

    $outputs = self::OUTPUTS[$job->task_type] ?? [];

    $output = collect($outputs)->firstWhere(
        'key',
        $outputKey
    );

    abort_if(
        $output === null,
        404,
        'Unknown output type.'
    );

    $directory = 'processed/jobs/'
        .$job->id.'/'
        .$output['path'];

    $disk = Storage::disk('s3');

    abort_unless(
        $disk->exists($directory.'/_SUCCESS'),
        404,
        'Spark output is incomplete.'
    );

    $files = array_values(array_filter(
        $disk->files($directory),
        static fn (string $file) =>
            str_starts_with(basename($file), 'part-')
            && str_ends_with($file, '.csv')
    ));

    abort_if(
        count($files) === 0,
        404,
        'CSV output not found.'
    );

    abort_if(
        count($files) > 1,
        409,
        'Multiple CSV parts found.'
    );

    $filename = 'job-'
        .$job->id.'-'
        .$outputKey.'.csv';

    return $disk->download(
        $files[0],
        $filename,
        [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]
    );
}
    private function readOutputTable(array $output): array
    {
        $disk = Storage::disk('s3');
$directory = $output['path'];

if (! $disk->exists($directory.'/_SUCCESS')) {
            return [
                'title' => $output['title'],
                'message' => 'النتائج غير متاحة: لا توجد علامة _SUCCESS في مجلد المخرجات. ربما لم تُنشأ هذه النتائج أو لم يكتمل توليدها.',
            ];
        }

       $files = array_values(array_filter(
    $disk->files($directory),
    fn ($file) => str_starts_with(basename($file), 'part-')
        && str_ends_with($file, '.csv')
));

        if ($files === false || $files === []) {
            return [
                'title' => $output['title'],
                'message' => 'النتائج غير متاحة: لم يُعثر على ملف CSV. ربما استُبدلت مخرجات هذا السجل الأقدم.',
            ];
        }

        $handle = $disk->readStream($files[0]);

if (! is_resource($handle)) {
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
    public function store(Request $request, Dataset $dataset)
{
    $validated = $request->validate([
        'task_type' => 'required|in:clustering,fpgrowth,regression,classification',
        'min_support' => 'nullable|numeric|gt:0|max:1',
        'min_confidence' => 'nullable|numeric|gt:0|max:1',
        'max_basket_size' => 'nullable|integer|min:2|max:500',
    ]);

    if ($dataset->status !== 'ready' || ! $dataset->cleaned_s3_key) {
        return back()->withErrors([
            'dataset' => 'يجب معالجة البيانات قبل تشغيل التحليل.',
        ]);
    }

    if (! Storage::disk('s3')->exists(
        $dataset->cleaned_s3_key.'/_SUCCESS'
    )) {
        return back()->withErrors([
            'dataset' => 'البيانات النظيفة غير متاحة على S3.',
        ]);
    }

    $bucket = config('filesystems.disks.s3.bucket');

    $inputPath = 's3a://'.$bucket.'/'.$dataset->cleaned_s3_key;

    $params = [];

    if ($validated['task_type'] === 'fpgrowth') {
        $params = [
            'min_support' =>
                $validated['min_support'] ?? 0.015,

            'min_confidence' =>
                $validated['min_confidence'] ?? 0.35,

            'max_basket_size' =>
                $validated['max_basket_size'] ?? 50,
        ];
    }

    $job = DB::transaction(function () use (
        $dataset,
        $validated,
        $inputPath,
        $params
    ) {
        $job = AnalyticsJob::create([
            'dataset_id' => $dataset->id,
            'task_type' => $validated['task_type'],
            'dataset_path' => $inputPath,
            'params' => $params,
            'status' => 'queued',
        ]);

        RunSparkTask::dispatch($job);

        return $job;
    });

    return redirect()
        ->route('datasets.index')
        ->with(
            'success',
            'تم إرسال مهمة التحليل رقم '.$job->id.' بنجاح.'
        );
}
}
