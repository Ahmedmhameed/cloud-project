<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>مهمة التحليل {{ $job->id }}</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #202827; background: #f4f6f3; }
        body { margin: 0; }
        main { max-width: 1120px; margin: 0 auto; padding: 32px 20px; }
        h1 { margin: 0 0 8px; font-size: 1.6rem; }
        h2 { margin: 28px 0 12px; font-size: 1.15rem; }
        .meta { color: #58625e; }
        .error, .notice { padding: 12px 14px; border-right: 4px solid #b44736; background: #fff; white-space: pre-wrap; }
        .notice { border-color: #9a6a18; }
        .table-wrap { overflow-x: auto; background: #fff; border: 1px solid #d9dfdb; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { padding: 9px 11px; border-bottom: 1px solid #e5e9e6; text-align: right; white-space: nowrap; }
        th { background: #eaf0ec; font-weight: 650; }
        th small { display: block; color: #64716b; font-weight: 400; direction: ltr; text-align: right; }
        .selected-row { background: #e6f2e9; }
        .selected-label { display: inline-block; padding: 3px 7px; border-radius: 3px; background: #245c3c; color: #fff; font-size: .78rem; }
        .cluster-name { color: #3e5548; font-weight: 600; }
        @media (max-width: 600px) { main { padding: 22px 14px; } }
    </style>
    <link rel="stylesheet" href="{{ asset('css/retail-ui.css') }}">
</head>
<body>
<main>
    <h1>مهمة التحليل رقم {{ $job->id }}</h1>
    <p class="meta">نوع التحليل: {{ $job->task_type }} · الحالة: {{ $job->status }}</p>

    @if (! $isCompleted)
        @if ($job->error_message)
            <p class="error">{{ $job->error_message }}</p>
        @endif
    @else
    @include('analytics-jobs.insights')
        @foreach ($tables as $table)
            <section>
                <h2>{{ $table['title'] }}</h2>

                @if (isset($table['message']))
                    <p class="notice">{{ $table['message'] }}</p>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead>
                            <tr>
                                @foreach ($table['headers'] as $header)
                                    <th>{{ $header['label'] }}<small>{{ $header['original'] }}</small></th>
                                @endforeach
                                @if (isset($table['selectedRowIndex']))
                                    <th>الاختيار</th>
                                @endif
                                @if (isset($table['clusterColumnIndex']))
                                    <th>توصيف العنقود</th>
                                @endif
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($table['rows'] as $rowIndex => $row)
                                <tr @class(['selected-row' => isset($table['selectedRowIndex']) && $table['selectedRowIndex'] === $rowIndex])>
                                    @foreach ($table['headers'] as $index => $header)
                                        <td>{{ $row[$index] ?? '' }}</td>
                                    @endforeach
                                    @if (isset($table['selectedRowIndex']))
                                        <td>
                                            @if ($table['selectedRowIndex'] === $rowIndex)
                                                <span class="selected-label">مختار</span>
                                            @endif
                                        </td>
                                    @endif
                                    @if (isset($table['clusterColumnIndex']))
                                        <td class="cluster-name">{{ $table['clusterLabels'][$rowIndex] ?? '' }}</td>
                                    @endif
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($table['truncated'])
                        <p class="meta">يُعرض أول 200 صف فقط.</p>
                    @endif
                @endif
            </section>
        @endforeach
    @endif
</main>
</body>
</html>
