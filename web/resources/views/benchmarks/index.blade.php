<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Performance Benchmark | Retail Analytics</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f0f5f9;
            color: #14253d;
            font-family: Tahoma, Arial, sans-serif;
        }

        header {
            background: #14253d;
            color: white;
            padding: 20px 4%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        header h2 {
            margin: 0;
        }

        header span {
            color: #f59e0b;
        }

        .btn {
            background: #f59e0b;
            color: #14253d;
            padding: 12px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
            display: inline-block;
        }

        .container {
            max-width: 1400px;
            margin: auto;
            padding: 35px 4%;
        }

        .subtitle {
            color: #64748b;
            line-height: 1.8;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin: 30px 0;
        }

        .stat {
            background: white;
            border: 1px solid #e2e8f0;
            border-top: 4px solid #f59e0b;
            border-radius: 12px;
            padding: 22px;
        }

        .stat small {
            color: #64748b;
        }

        .stat strong {
            font-size: 32px;
            display: block;
            margin-top: 12px;
        }

        .card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 25px;
        }

        .card h2 {
            margin-top: 0;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            min-width: 770px;
            text-align: center;
            font-size: 14px;
            direction: ltr;
        }

        th {
            background: #14253d;
            color: white;
            padding: 15px 8px;
        }

        td {
            padding: 14px 8px;
            border-bottom: 1px solid #e2e8f0;
        }

        tr:nth-child(even) {
            background: #f8fafc;
        }

        .success {
            color: #166534;
            background: #dcfce7;
            border-radius: 6px;
            padding: 5px 10px;
            display: inline-block;
            font-weight: bold;
        }

        .chart {
            margin: 30px 0;
        }

        .bar-row {
            display: grid;
            grid-template-columns: 105px 1fr 100px;
            align-items: center;
            gap: 12px;
            direction: ltr;
            margin: 20px 0;
            font-size: 14px;
        }

        .track {
            height: 28px;
            border-radius: 5px;
            background: #eef2f6;
            overflow: hidden;
        }

        .bar {
            height: 100%;
            border-radius: 5px;
        }

        .formula {
            direction: ltr;
            text-align: center;
            background: #f1f5f9;
            padding: 16px;
            border-radius: 8px;
            font-weight: bold;
            margin: 10px 0;
        }

        @media (max-width: 850px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .bar-row {
                grid-template-columns: 75px 1fr 75px;
            }

            .card {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>Retail <span>Analytics</span></h2>

    <a href="{{ route('datasets.index') }}" class="btn">
        العودة إلى لوحة التحكم
    </a>
</header>

<main class="container">

    <h1>اختبارات الأداء والتوسع</h1>

    <p class="subtitle">
        مقارنة أداء المعالجة الموزعة باستخدام Apache Spark
        على Amazon EC2 مع ثبات البيانات وإعدادات التحليل.
    </p>

    <section class="stats">

        <div class="stat">
            <small>التجارب الناجحة</small>
            <strong>{{ $completedRuns }}/24</strong>
        </div>

        <div class="stat">
            <small>الخوارزميات المختبرة</small>
            <strong>2</strong>
        </div>

        <div class="stat">
            <small>تكوينات الاختبار</small>
            <strong>4</strong>
        </div>

        <div class="stat">
            <small>أقصى عدد Workers مستهدف</small>
            <strong>8</strong>
        </div>

    </section>

    @foreach ($tasks as $task => $title)

        @php
            $rows = $results[$task];

            $maxTime = max(
                1,
                collect($rows)->max('average') ?? 1
            );

            $colors = [
                1 => '#94a3b8',
                2 => '#2563eb',
                4 => '#f59e0b',
                8 => '#16a34a',
            ];
        @endphp

        <section class="card">

            <h2>{{ $title }}</h2>

            <p class="subtitle">
                متوسط زمن التنفيذ بالثواني — القيمة الأقل أفضل.
            </p>

            <div class="chart">

                @foreach ($rows as $row)

                    <div class="bar-row">

                        <strong>
                            {{ $row['workers'] }} Workers
                        </strong>

                        <div class="track">

                            @if ($row['average'] !== null)

                                <div
                                    class="bar"
                                    style="
                                        width: {{ ($row['average'] / $maxTime) * 100 }}%;
                                        background: {{ $colors[$row['workers']] }};
                                    "
                                ></div>

                            @endif

                        </div>

                        <strong>
                            {{ $row['average'] !== null
                                ? number_format($row['average'], 2) . ' s'
                                : 'N/A' }}
                        </strong>

                    </div>

                @endforeach

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Workers</th>
                            <th>CPU Cores</th>
                            <th>Run 1</th>
                            <th>Run 2</th>
                            <th>Run 3</th>
                            <th>Average</th>
                            <th>Speedup</th>
                            <th>Efficiency</th>
                        </tr>
                    </thead>

                    <tbody>

                        @foreach ($rows as $row)

                            <tr>

                                <td>
                                    <strong>{{ $row['workers'] }}</strong>
                                </td>

                                <td>{{ $row['cores'] }}</td>

                                @for ($run = 1; $run <= 3; $run++)
                                    <td>
                                        {{ isset($row['runs'][$run])
                                            ? number_format($row['runs'][$run], 3)
                                            : '—' }}
                                    </td>
                                @endfor

                                <td>
                                    {{ $row['average'] !== null
                                        ? number_format($row['average'], 3) . ' s'
                                        : '—' }}
                                </td>

                                <td>
                                    @if ($row['speedup'] !== null)

                                        <span class="success">
                                            {{ number_format($row['speedup'], 2) }}×
                                        </span>

                                    @else
                                        —
                                    @endif
                                </td>

                                <td>
                                    {{ $row['efficiency'] !== null
                                        ? number_format($row['efficiency'], 2) . '%'
                                        : '—' }}
                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        </section>

    @endforeach

    <section class="card">

        <h2>طريقة احتساب الأداء</h2>

        <div class="formula">
            Speedup = T(1) / T(N)
        </div>

        <div class="formula">
            Efficiency = (Speedup / N) × 100%
        </div>

        <p class="subtitle">
            تم اعتماد متوسط ثلاث تجارب ناجحة لكل خوارزمية
            ولكل تكوين من تكوينات Spark Cluster،
            واستخدام Worker واحد كمرجع للمقارنة.
        </p>

    </section>

</main>

</body>
</html>