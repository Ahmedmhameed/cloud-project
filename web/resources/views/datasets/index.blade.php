
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Retail Analytics | Dashboard</title>

    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f3f6fa;
            color: #172b4d;
            font-family: Tahoma, Arial, sans-serif;
            font-size: 14px;
        }

        a { text-decoration: none; color: inherit; }

        .sidebar {
            width: 235px;
            background: #142438;
            color: white;
            position: fixed;
            right: 0;
            top: 0;
            bottom: 0;
            padding: 28px 18px;
        }

        .brand {
            font-size: 21px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .brand span { color: #ffad42; }

        .brand-description {
            color: #a6b9ce;
            font-size: 12px;
            margin-bottom: 35px;
        }

        .nav-link {
            display: block;
            padding: 14px 12px;
            margin-bottom: 8px;
            border-radius: 8px;
            color: #d5e2ef;
        }

        .nav-link:hover, .nav-link.active {
            background: #294057;
            color: white;
        }

        .main {
            margin-right: 235px;
            padding: 32px;
            max-width: 1650px;
        }

        h1 { margin: 0 0 8px; font-size: 28px; }
        h2 { margin: 0 0 20px; font-size: 19px; }

        .subtitle {
            color: #64748b;
            line-height: 1.8;
            margin-bottom: 28px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 24px;
        }

        .card {
            background: white;
            border: 1px solid #e0e7ef;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 22px;
            box-shadow: 0 3px 12px #172b4d06;
        }

        .stat {
            background: white;
            border: 1px solid #e0e7ef;
            border-radius: 12px;
            padding: 22px;
            border-top: 4px solid #ed960e;
        }

        .stat-label { color: #64748b; }
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            margin-top: 12px;
        }

        .upload-area {
            padding: 28px;
            border: 2px dashed #b9c8d9;
            border-radius: 10px;
            background: #f8fafc;
            text-align: center;
        }

        .upload-area input {
            display: block;
            margin: 20px auto;
            max-width: 100%;
        }

        .upload-hint {
            color: #64748b;
            font-size: 13px;
            line-height: 1.8;
        }

        .button {
            display: inline-block;
            border: none;
            border-radius: 7px;
            background: #ed960e;
            color: #142438;
            padding: 12px 24px;
            font-weight: bold;
            cursor: pointer;
        }

        .button:hover { background: #ffc063; }

        .alert {
            margin-bottom: 20px;
            border-radius: 8px;
            padding: 15px;
            line-height: 1.7;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            white-space: nowrap;
        }

        th, td {
            padding: 14px;
            border-bottom: 1px solid #e8edf3;
            text-align: right;
        }

        th {
            background: #f1f5f9;
            color: #52647b;
            font-size: 13px;
        }

        tbody tr:hover { background: #f8fafc; }

        .badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: bold;
        }

        .uploaded, .completed, .ready {
            background: #dcfce7;
            color: #166534;
        }

        .uploading, .running, .processing, .queued {
            background: #fef3c7;
            color: #92400e;
        }

        .failed {
            background: #fee2e2;
            color: #991b1b;
        }

        .result-link {
            color: #1766b1;
            font-weight: bold;
        }

        .empty {
            padding: 30px;
            text-align: center;
            color: #64748b;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 18px;
            margin-top: 20px;
        }

        .pagination a {
            padding: 8px 14px;
            border: 1px solid #dbe3ec;
            border-radius: 6px;
        }

        @media (max-width: 1000px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
            .main { padding: 20px; }
        }

        @media (max-width: 650px) {
            .sidebar {
                position: relative;
                width: 100%;
            }
            .brand-description { margin-bottom: 10px; }
            .nav-link {
                display: inline-block;
                padding: 10px;
            }
            .main {
                margin-right: 0;
                padding: 16px;
            }
            .stats { gap: 10px; }
            .stat { padding: 15px; }
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/retail-ui.css') }}">
</head>

<body>

<aside class="sidebar">
    <div class="brand">Retail <span>Analytics</span></div>
    <div class="brand-description">Cloud Computing & Apache Spark</div>

    <nav>
        <a class="nav-link active" href="{{ route('datasets.index') }}">لوحة التحكم</a>
        <a class="nav-link" href="#upload">رفع البيانات</a>
        <a class="nav-link" href="#datasets">إدارة البيانات</a>
        <a class="nav-link" href="#jobs">مهام التحليل</a>
    </nav>
</aside>

<main class="main">

    <h1>لوحة التحكم</h1>

    <p class="subtitle">
        إدارة البيانات ومتابعة عمليات التحليل باستخدام Amazon S3 و Apache Spark.
    </p>
    <a href="{{ route('benchmarks.index') }}"
   style="
       display: inline-block;
       background: #14253d;
       color: white;
       padding: 12px 20px;
       border-radius: 8px;
       text-decoration: none;
       margin: 15px 0;
   ">
    عرض اختبارات الأداء - Performance Benchmark
</a>

    <section class="stats">
        <div class="stat">
            <div class="stat-label">إجمالي ملفات البيانات</div>
            <div class="stat-value">{{ $stats['datasets'] }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">بانتظار المعالجة</div>
            <div class="stat-value">{{ $stats['uploaded'] }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">إجمالي المهام</div>
            <div class="stat-value">{{ $stats['jobs'] }}</div>
        </div>

        <div class="stat">
            <div class="stat-label">المهام المكتملة</div>
            <div class="stat-value">{{ $stats['completed'] }}</div>
        </div>
    </section>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-error">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <section class="card" id="upload">
        <h2>رفع ملف بيانات جديد</h2>

        <form action="{{ route('datasets.store') }}"
              method="POST"
              enctype="multipart/form-data">

            @csrf

            <div class="upload-area">
                <h3>اختر ملف البيانات من جهازك</h3>

                <p class="upload-hint">
                    الصيغ المدعومة: CSV، JSON، Parquet<br>
                    الحد الأقصى لحجم الملف: 128 MB
                </p>

                <input
                    type="file"
                    name="dataset"
                    accept=".csv,.json,.parquet"
                    required
                >

                <button type="submit" class="button">
                    رفع إلى Amazon S3
                </button>
            </div>
        </form>
    </section>

    <section class="card" id="datasets">
        <h2>ملفات البيانات المرفوعة</h2>

        <div class="table-wrapper">
            <div class="ra-table-wrapper">

<table class="ra-datasets-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>اسم الملف</th>
                        <th>الصيغة</th>
                        <th>الحجم</th>
                        <th>الحالة</th>
                        <th>تاريخ الرفع</th>
                        <th>الإجراءات</th>
                    </tr>
                    <colgroup>
    <col style="width: 5%">
    <col style="width: 20%">
    <col style="width: 10%">
    <col style="width: 10%">
    <col style="width: 12%">
    <col style="width: 15%">
    <col style="width: 28%">
</colgroup>
                </thead>

                <tbody>
                    @forelse($datasets as $dataset)
                        <tr>
                            <td>{{ $dataset->id }}</td>
                            <td>{{ $dataset->original_name }}</td>
                            <td>{{ strtoupper($dataset->format) }}</td>

<td>
    @if ($dataset->size_bytes >= 1048576)
        {{ number_format($dataset->size_bytes / 1048576, 2) }} MiB
    @elseif ($dataset->size_bytes >= 1024)
        {{ number_format($dataset->size_bytes / 1024, 2) }} KiB
    @else
        {{ $dataset->size_bytes }} B
    @endif
</td>

                            <td>
                                <span class="badge {{ $dataset->status }}">
                                    {{ $dataset->status }}
                                </span>
                            </td>
                            <td>{{ $dataset->created_at->format('Y-m-d') }}</td>
                            <td>
    @if(in_array($dataset->status, ['uploaded', 'failed']))

        <form action="{{ route('datasets.prepare', $dataset) }}"
              method="POST">

            @csrf

            @if($dataset->format === 'json')
                <label style="display:block; margin-bottom:8px;">
                    <input type="checkbox"
                           name="json_multiline"
                           value="1">
                    JSON متعدد الأسطر
                </label>
            @endif

            <button type="submit" class="button">
                {{ $dataset->status === 'failed'
                    ? 'إعادة المعالجة'
                    : 'معالجة البيانات' }}
            </button>

        </form>

    @elseif($dataset->status === 'processing')

        <span class="badge processing">
            قيد المعالجة...
        </span>

    @elseif($dataset->status === 'ready')

        <a class="button"
   href="{{ route('datasets.measures', $dataset) }}">
    عرض الإحصائيات
</a>
<form action="{{ route('datasets.analytics.store', $dataset) }}"
      method="POST"
      style="margin-top:12px;">

    @csrf

    <select name="task_type"
            required
            style="padding:10px; border:1px solid #cbd5e1; border-radius:6px;">

        <option value="clustering">
            K-Means Clustering
        </option>

        <option value="fpgrowth">
            FP-Growth
        </option>
        <option value="regression">Linear Regression</option>
        <option value="classification">Random Forest Classification</option>
    </select>

    <details style="margin:12px 0;">
        <summary>إعدادات FP-Growth</summary>

        <div style="margin-top:10px;">

            <label>Min Support</label>

            <input type="number"
                   name="min_support"
                   min="0.0001"
                   max="1"
                   step="0.0001"
                   value="0.015">

        </div>

        <div style="margin-top:10px;">

            <label>Min Confidence</label>

            <input type="number"
                   name="min_confidence"
                   min="0.0001"
                   max="1"
                   step="0.0001"
                   value="0.35">

        </div>

        <div style="margin-top:10px;">

            <label>Max Basket Size</label>

            <input type="number"
                   name="max_basket_size"
                   min="2"
                   max="500"
                   value="50">

        </div>
    </details>

    <button type="submit" class="button">
        تشغيل التحليل
    </button>

</form>

    @else

        <span>—</span>

    @endif
</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">
                                لا توجد ملفات مسجلة بعد.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>

        @if($datasets->hasPages())
            <div class="pagination">
                @if($datasets->previousPageUrl())
                    <a href="{{ $datasets->previousPageUrl() }}">السابق</a>
                @endif

                <span>{{ $datasets->currentPage() }} / {{ $datasets->lastPage() }}</span>

                @if($datasets->nextPageUrl())
                    <a href="{{ $datasets->nextPageUrl() }}">التالي</a>
                @endif
            </div>
        @endif
    </section>

    <section class="card" id="jobs">
        <h2>آخر مهام التحليل</h2>
<a class="card" href="{{ route('benchmarks.index') }}">
    اختبارات الأداء
</a>
        <div class="table-wrapper">
            <div class="ra-table-wrapper">

<table class="ra-datasets-table">
                <thead>
                    <tr>
                        <th>Job ID</th>
                        <th>نوع التحليل</th>
                        <th>الحالة</th>
                        <th>النتائج</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($recentJobs as $job)
                        <tr>
                            <td>{{ $job->id }}</td>
                            <td>{{ $job->task_type }}</td>
                            <td>
                                <span class="badge {{ $job->status }}">
                                    {{ $job->status }}
                                </span>
                            </td>
                            <td>
                                <a class="result-link"
                                   href="{{ route('analytics-jobs.show', $job) }}">
                                    {{ $job->status === 'completed' ? 'عرض النتائج' : 'عرض الحالة' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty">
                                لا توجد مهام تحليل حتى الآن.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
