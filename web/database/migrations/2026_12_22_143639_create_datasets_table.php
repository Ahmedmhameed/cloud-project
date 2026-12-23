<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('datasets', function (Blueprint $table) {
    $table->id();
    $table->string('original_name');
    $table->string('s3_key')->unique();
    $table->string('format');
    $table->unsignedBigInteger('size_bytes');
    $table->string('status')->default('uploaded');
    $table->string('cleaned_s3_key')->nullable();
    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('datasets');
    }
};
