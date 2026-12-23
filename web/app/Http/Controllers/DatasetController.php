<?php

namespace App\Http\Controllers;

use App\Jobs\PrepareDataset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\AnalyticsJob;
use App\Models\Dataset;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;


class DatasetController extends Controller
{
   public function index()
{
    $datasets = Dataset::latest()->paginate(15);

    $stats = [
        'datasets' => Dataset::count(),
        'uploaded' => Dataset::where('status', 'uploaded')->count(),
        'jobs' => AnalyticsJob::count(),
        'completed' => AnalyticsJob::where('status', 'completed')->count(),
    ];

    $recentJobs = AnalyticsJob::latest()->limit(5)->get();

    return view('datasets.index', compact(
        'datasets',
        'stats',
        'recentJobs'
    ));
}

    public function store(Request $request)
    {
        $request->validate([
            'dataset' => [
                'required',
                'file',
                'extensions:csv,json,parquet',
                'max:131072',
            ],
        ]);

        $file = $request->file('dataset');

        $format = strtolower($file->getClientOriginalExtension());
        $filename = Str::uuid().'.'.$format;
        $s3Key = 'raw/datasets/'.$filename;

        $dataset = null;

        try {
            $dataset = Dataset::create([
                'original_name' => $file->getClientOriginalName(),
                's3_key' => $s3Key,
                'format' => $format,
                'size_bytes' => $file->getSize(),
                'status' => 'uploading',
                'cleaned_s3_key' => null,
            ]);

            $storedPath = $file->storeAs(
                'raw/datasets',
                $filename,
                's3'
            );

            if ($storedPath === false) {
                throw new RuntimeException('S3 upload failed.');
            }

            $dataset->update([
                'status' => 'uploaded',
            ]);

            return back()->with(
                'success',
                'تم رفع الملف إلى Amazon S3 بنجاح.'
            );

        } catch (Throwable $exception) {
            report($exception);

            if ($dataset !== null) {
                $dataset->update([
                    'status' => 'failed',
                ]);
            }

            return back()->withErrors([
                'dataset' => 'تعذر رفع الملف. يرجى المحاولة مرة أخرى.',
            ]);
        }
    }
    public function prepare(Request $request, Dataset $dataset)
{
    $request->validate([
        'json_multiline' => ['nullable', 'boolean'],
    ]);

    if (! in_array($dataset->status, ['uploaded', 'failed'], true)) {
        return back()->withErrors([
            'dataset' => 'الملف غير متاح للمعالجة حالياً.',
        ]);
    }

    if (! Storage::disk('s3')->exists($dataset->s3_key)) {
        return back()->withErrors([
            'dataset' => 'ملف البيانات غير موجود على Amazon S3.',
        ]);
    }

    $jsonMultiline = $dataset->format === 'json'
        && $request->boolean('json_multiline');

    $queued = DB::transaction(function () use ($dataset, $jsonMultiline) {
        $updated = Dataset::whereKey($dataset->id)
            ->whereIn('status', ['uploaded', 'failed'])
            ->update([
                'status' => 'processing',
                'cleaned_s3_key' => null,
            ]);

        if ($updated !== 1) {
            return false;
        }

        PrepareDataset::dispatch(
            $dataset->id,
            $jsonMultiline
        );

        return true;
    });

    if (! $queued) {
        return back()->withErrors([
            'dataset' => 'تم إرسال الملف للمعالجة مسبقاً.',
        ]);
    }

    return back()->with(
        'success',
        'تم إرسال الملف إلى Spark للمعالجة بنجاح.'
    );
}
public function measures(Dataset $dataset)
{
    abort_unless($dataset->status === 'ready', 409);

    $outputs = [
        'dataset_shape' => 'حجم البيانات',
        'column_types' => 'أنواع الأعمدة',
        'missing_percentage_comparison' => 'مقارنة القيم الناقصة',
        'distinct_counts' => 'القيم المتميزة',
        'quantity_price_summary' => 'إحصائيات الكمية والسعر',
        'outliers_check' => 'القيم المتطرفة',
        'duplicates_check' => 'الصفوف المكررة',
    ];

    $tables = [];

    foreach ($outputs as $folder => $title) {
        $directory = 'processed/datasets/'
            .$dataset->id.'/measures/'.$folder;

        $tables[] = $this->readMeasureTable($directory, $title);
    }

    return view('datasets.measures', compact('dataset', 'tables'));
}

private function readMeasureTable(string $directory, string $title): array
{
    $disk = Storage::disk('s3');

    try {
        if (! $disk->exists($directory.'/_SUCCESS')) {
            throw new RuntimeException('Incomplete output.');
        }

        $files = array_values(array_filter(
            $disk->files($directory),
            fn ($file) => str_starts_with(basename($file), 'part-')
                && str_ends_with($file, '.csv')
        ));

        if (count($files) !== 1) {
            throw new RuntimeException('Expected one CSV output.');
        }

        $handle = $disk->readStream($files[0]);

        if (! is_resource($handle)) {
            throw new RuntimeException('Cannot read output.');
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');

            if ($headers === false) {
                throw new RuntimeException('Empty CSV file.');
            }

            $rows = [];
            $truncated = false;

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }

                if (count($rows) >= 200) {
                    $truncated = true;
                    break;
                }

                $rows[] = $row;
            }

            return [
                'title' => $title,
                'headers' => $headers,
                'rows' => $rows,
                'truncated' => $truncated,
            ];
        } finally {
            fclose($handle);
        }

    } catch (Throwable $exception) {
        report($exception);

        return [
            'title' => $title,
            'message' => 'تعذر قراءة النتائج من Amazon S3.',
        ];
    }
}
}