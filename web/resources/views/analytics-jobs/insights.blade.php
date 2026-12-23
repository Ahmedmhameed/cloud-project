@php

    $charts = [];
    $indicators = [];

    $number = static function ($value) {
        $value = str_replace(
            [',', '%', '٪'],
            '',
            (string) $value
        );

        return is_numeric($value)
            ? (float) $value
            : null;
    };

    $addChart = static function (
        $title,
        $caption,
        $points,
        $unit = '',
        $scale = null
    ) use (&$charts) {

        $points = array_values(array_filter(
            $points,
            fn ($point) => $point['value'] !== null
        ));

        if ($points !== []) {
            $charts[] = [
                'title' => $title,
                'caption' => $caption,
                'points' => $points,
                'unit' => $unit,
                'scale' => $scale,
            ];
        }
    };

    foreach ($tables ?? [] as $table) {

        if (
            empty($table['originalHeaders'])
            || empty($table['rows'])
        ) {
            continue;
        }

        $headers = $table['originalHeaders'];
        $records = [];

        foreach ($table['rows'] as $row) {
            $record = [];

            foreach ($headers as $index => $header) {
                $record[$header] = $row[$index] ?? '';
            }

            $records[] = $record;
        }

        // K-Means: Silhouette

        if (
            in_array('k', $headers, true)
            && in_array('silhouette', $headers, true)
        ) {
            $points = array_map(
                fn ($row) => [
                    'label' => 'K = '.$row['k'],
                    'value' => $number($row['silhouette']),
                ],
                $records
            );

            $addChart(
                'مقارنة معامل Silhouette',
                'القيمة الأعلى أفضل',
                $points,
                '',
                1
            );
        }

        // K-Means: WSSSE

        if (
            in_array('k', $headers, true)
            && in_array('wssse', $headers, true)
        ) {
            $points = array_map(
                fn ($row) => [
                    'label' => 'K = '.$row['k'],
                    'value' => $number($row['wssse']),
                ],
                $records
            );

            $addChart(
                'مقارنة WSSSE',
                'مجموع مربعات المسافات داخل العناقيد',
                $points
            );
        }

        // K-Means: Customer distribution

        if (
            in_array('cluster', $headers, true)
            && in_array('customer_count', $headers, true)
        ) {
            $points = array_map(
                fn ($row) => [
                    'label' => 'عنقود '.$row['cluster'],
                    'value' => $number($row['customer_count']),
                ],
                $records
            );

            $addChart(
                'توزيع العملاء على العناقيد',
                'عدد العملاء داخل كل عنقود',
                $points
            );
        }

        // K-Means: Average spend

        if (
            in_array('cluster', $headers, true)
            && in_array('avg_total_spend', $headers, true)
        ) {
            $points = array_map(
                fn ($row) => [
                    'label' => 'عنقود '.$row['cluster'],
                    'value' => $number($row['avg_total_spend']),
                ],
                $records
            );

            $addChart(
                'متوسط الإنفاق حسب العنقود',
                'مقارنة متوسط إنفاق العملاء',
                $points
            );
        }

        // FP-Growth: Lift

        if (
            in_array('antecedent', $headers, true)
            && in_array('consequent', $headers, true)
            && in_array('lift', $headers, true)
        ) {
            $points = array_map(
                fn ($row) => [
                    'label' => $row['antecedent']
                        .' → '.$row['consequent'],
                    'value' => $number($row['lift']),
                ],
                array_slice($records, 0, 10)
            );

            $addChart(
                'قوة ارتباط المنتجات',
                'Lift لأول عشر قواعد معروضة',
                $points
            );
        }

        // FP-Growth: Confidence

        if (
            in_array('confidence', $headers, true)
            && in_array('antecedent', $headers, true)
            && in_array('consequent', $headers, true)
        ) {
            $points = array_map(
                function ($row) use ($number) {

                    $value = $number($row['confidence']);

                    return [
                        'label' => $row['antecedent']
                            .' → '.$row['consequent'],
                        'value' => $value === null
                            ? null
                            : $value * 100,
                    ];
                },
                array_slice($records, 0, 10)
            );

            $addChart(
                'مستوى الثقة بقواعد الارتباط',
                'Confidence لأول عشر قواعد معروضة',
                $points,
                '%',
                100
            );
        }

        // FP-Growth: Frequent itemsets

        if (
            in_array('items_str', $headers, true)
            && in_array('freq', $headers, true)
        ) {
            $points = array_map(
                fn ($row) => [
                    'label' => $row['items_str'],
                    'value' => $number($row['freq']),
                ],
                array_slice($records, 0, 10)
            );

            $addChart(
                'مجموعات المنتجات المتكررة',
                'التكرار لأول عشر مجموعات معروضة',
                $points
            );
        }

        // Regression and Classification metrics

        if (
            in_array('metric', $headers, true)
            && in_array('value', $headers, true)
        ) {

            $metrics = [];

            foreach ($records as $row) {
                $metrics[$row['metric']] = $number($row['value']);
            }

            // Linear Regression

            if (isset($metrics['rmse'])) {

                $addChart(
                    'مقارنة RMSE',
                    'القيمة الأقل أفضل',
                    [
                        [
                            'label' => 'Linear Regression',
                            'value' => $metrics['rmse'] ?? null,
                        ],
                        [
                            'label' => 'Baseline',
                            'value' => $metrics['baseline_rmse'] ?? null,
                        ],
                    ]
                );

                $addChart(
                    'مقارنة MAE',
                    'القيمة الأقل أفضل',
                    [
                        [
                            'label' => 'Linear Regression',
                            'value' => $metrics['mae'] ?? null,
                        ],
                        [
                            'label' => 'Baseline',
                            'value' => $metrics['baseline_mae'] ?? null,
                        ],
                    ]
                );

                if (isset($metrics['r2'])) {
                    $indicators[] = [
                        'label' => 'R² — معامل التحديد',
                        'value' => $metrics['r2'],
                    ];
                }
            }

            // Random Forest

            if (isset($metrics['accuracy'])) {

                $classificationMetrics = [
                    'accuracy' => 'Accuracy',
                    'precision' => 'Precision',
                    'recall' => 'Recall',
                    'f1_score' => 'F1 Score',
                    'baseline_accuracy' => 'Baseline Accuracy',
                ];

                $points = [];

                foreach (
                    $classificationMetrics as $key => $label
                ) {
                    if (isset($metrics[$key])) {
                        $points[] = [
                            'label' => $label,
                            'value' => $metrics[$key] * 100,
                        ];
                    }
                }

                $addChart(
                    'مؤشرات أداء Random Forest',
                    'مقارنة أداء المصنف والنموذج المرجعي',
                    $points,
                    '%',
                    100
                );

                foreach ([
                    'auc_roc' => 'ROC-AUC',
                    'auc_pr' => 'PR-AUC',
                ] as $key => $label) {

                    if (isset($metrics[$key])) {
                        $indicators[] = [
                            'label' => $label,
                            'value' => $metrics[$key],
                        ];
                    }
                }
            }
        }

        // Random Forest: Confusion matrix

        if (
            in_array('actual_class', $headers, true)
            && in_array('predicted_class', $headers, true)
            && in_array('customer_count', $headers, true)
        ) {

            $labels = [
                '0-0' => 'True Negative',
                '0-1' => 'False Positive',
                '1-0' => 'False Negative',
                '1-1' => 'True Positive',
            ];

            $points = [];

            foreach ($records as $row) {

                $key = $row['actual_class']
                    .'-'.$row['predicted_class'];

                $points[] = [
                    'label' => $labels[$key] ?? $key,
                    'value' => $number($row['customer_count']),
                ];
            }

            $addChart(
                'Confusion Matrix',
                'مقارنة التصنيفات الصحيحة والخاطئة',
                $points
            );
        }
    }

@endphp

@if ($job->status === 'completed')

    <section class="ra-insights">

        @if ($charts !== [] || $indicators !== [])

            <h2 class="ra-section-title">
                التحليل البصري للنتائج
            </h2>

            <div class="ra-chart-grid">

                @foreach ($charts as $chart)

                    @php
                        $maximum = $chart['scale'] ?? max(
                            array_map(
                                fn ($point) => abs($point['value']),
                                $chart['points']
                            )
                        );

                        $maximum = max($maximum, 0.000001);
                    @endphp

                    <article class="ra-chart-card">

                        <h3>{{ $chart['title'] }}</h3>

                        <div class="ra-chart-caption">
                            {{ $chart['caption'] }}
                        </div>

                        @foreach ($chart['points'] as $point)

                            @php
                                $width = min(
                                    100,
                                    abs($point['value'])
                                        / $maximum * 100
                                );
                            @endphp

                            <div class="ra-bar-item">

                                <div class="ra-bar-info">

                                    <span class="ra-bar-label">
                                        {{ $point['label'] }}
                                    </span>

                                    <span class="ra-bar-value">
                                        {{ number_format(
                                            $point['value'],
                                            4
                                        ) }}{{ $chart['unit'] }}
                                    </span>

                                </div>

                                <div class="ra-bar-track">

                                    <span
                                        class="ra-bar-fill {{ $point['value'] < 0 ? 'ra-bar-negative' : '' }}"
                                        style="width: {{ $width }}%"
                                    ></span>

                                </div>

                            </div>

                        @endforeach

                    </article>

                @endforeach

                @if ($indicators !== [])

                    <article class="ra-chart-card">

                        <h3>مؤشرات تقييم النموذج</h3>

                        @foreach ($indicators as $indicator)

                            <div class="ra-kpi">

                                <span>
                                    {{ $indicator['label'] }}
                                </span>

                                <strong>
                                    {{ number_format(
                                        $indicator['value'],
                                        4
                                    ) }}
                                </strong>

                            </div>

                        @endforeach

                    </article>

                @endif

            </div>

        @endif

        <section class="ra-download-box">

            <h2 class="ra-section-title">
                تحميل ملفات النتائج
            </h2>

            <p class="ra-chart-caption">
                تحميل ملفات CSV الأصلية من Amazon S3.
            </p>

            <div class="ra-download-actions">

                @foreach ($tables ?? [] as $table)

                    @if (
                        isset($table['key'])
                        && isset($table['rows'])
                    )

                        <a
                            class="ra-download-btn"
                            href="{{ route(
                                'analytics-jobs.download',
                                [
                                    'job' => $job->id,
                                    'outputKey' => $table['key'],
                                ]
                            ) }}"
                        >
                            تحميل {{ $table['title'] }} — CSV
                        </a>

                    @endif

                @endforeach

            </div>

        </section>

    </section>

@endif