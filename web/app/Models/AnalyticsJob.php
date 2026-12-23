<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsJob extends Model
{

    protected $fillable = [
        'dataset_id',
        'task_type',
        'dataset_path',
        'params',
        'status',
        'output_path',
        'error_message',
        'started_at',
        'finished_at',
        
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
