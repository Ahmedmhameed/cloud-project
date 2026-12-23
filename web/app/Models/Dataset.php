<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dataset extends Model
{
    protected $fillable = [
        'original_name',
        's3_key',
        'format',
        'size_bytes',
        'status',
        'cleaned_s3_key',
    ];
}
