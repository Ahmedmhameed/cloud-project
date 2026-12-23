<?php

use App\Http\Controllers\AnalyticsJobController;
use App\Http\Controllers\DatasetController;
use Illuminate\Support\Facades\Route;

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