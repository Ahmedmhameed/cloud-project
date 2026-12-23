<?php

use App\Http\Controllers\AnalyticsJobController;
use App\Http\Controllers\DatasetController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BenchmarkController;

Route::redirect('/', '/datasets');

Route::get('/datasets', [DatasetController::class, 'index'])
    ->name('datasets.index');

Route::post('/datasets', [DatasetController::class, 'store'])
    ->name('datasets.store');

Route::get('/analytics-jobs/{job}', [AnalyticsJobController::class, 'show'])
    ->name('analytics-jobs.show');

    Route::post('/datasets/{dataset}/prepare', [DatasetController::class, 'prepare'])
    ->name('datasets.prepare');

    Route::get('/datasets/{dataset}/measures', [DatasetController::class, 'measures'])
    ->name('datasets.measures');
    
    Route::post('/datasets/{dataset}/analytics-jobs', [
    AnalyticsJobController::class,
    'store'
])->name('datasets.analytics.store');

Route::get('/benchmarks', [BenchmarkController::class, 'index'])
    ->name('benchmarks.index');

    Route::get(
    '/analytics-jobs/{job}/download/{outputKey}',
    [AnalyticsJobController::class, 'download']
)->name('analytics-jobs.download');