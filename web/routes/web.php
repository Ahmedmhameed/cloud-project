<?php

use App\Http\Controllers\AnalyticsJobController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/analytics-jobs/{job}', [AnalyticsJobController::class, 'show'])
    ->name('analytics-jobs.show');
