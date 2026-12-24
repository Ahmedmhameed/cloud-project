<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_jobs', function (Blueprint $table) {
            $table->foreignId('dataset_id')
                ->nullable()
                ->constrained('datasets');
        });
    }

    public function down(): void
    {
        Schema::table('analytics_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dataset_id');
        });
    }
};