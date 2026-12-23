
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إحصائيات البيانات | Retail Analytics</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: #f3f6fa;
            color: #172b4d;
            font-family: Tahoma, Arial, sans-serif;
        }

        header {
            background: #142438;
            color: white;
            padding: 24px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        header strong {
            font-size: 21px;
        }

        header strong span {
            color: #ffad42;
        }

        .container {
            max-width: 1450px;
            margin: auto;
            padding: 30px 24px;
        }

        h1 { font-size: 26px; }
        h2 { font-size: 19px; }

        .subtitle {
            color: #64748b;
            margin-bottom: 26px;
        }

        .card {
            background: white;
            padding: 24px;
            border: 1px solid #e0e7ef;
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        th, td {
            padding: 14px;
            border-bottom: 1px solid #e8edf3;
            text-align: right;
            white-space: nowrap;
        }

        th {
            background: #f1f5f9;
            color: #52647b;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        .button {
            background: #ed960e;
            color: #142438;
            border-radius: 7px;
            padding: 12px 20px;
            text-decoration: none;
            font-weight: bold;
        }

        .badge {
            background: #dcfce7;
            color: #166534;
            border-radius: 6px;
            padding: 7px 12px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 15px;
            border-radius: 8px;
        }

        .hint {
            color: #64748b;
            font-size: 13px;
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/retail-ui.css') }}">
</head>

<body>

<header>
    <strong>Retail <span>Analytics</span></strong>

    <a class="button" href="{{ route('datasets.index') }}">
        العودة إلى لوحة التحكم
    </a>
</header>

<main class="container">

    <h1>إحصائيات وجودة البيانات</h1>

    <p class="subtitle">
        الملف: {{ $dataset->original_name }}
        — Dataset #{{ $dataset->id }}
    </p>

    <span class="badge">جاهز للتحليل</span>

    <br><br>

    @foreach($tables as $table)
        <section class="card">
            <h2>{{ $table['title'] }}</h2>

            @if(isset($table['message']))

                <div class="error">
                    {{ $table['message'] }}
                </div>

            @else

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                @foreach($table['headers'] as $header)
                                    <th>{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>

                        <tbody>
                            @foreach($table['rows'] as $row)
                                <tr>
                                    @foreach($table['headers'] as $index => $header)
                                        <td>
                                            {{ $row[$index] ?? '' }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($table['truncated'])
                    <p class="hint">
                        يتم عرض أول 200 صف من النتائج.
                    </p>
                @endif

            @endif
        </section>
    @endforeach

</main>
</body>
</html>
