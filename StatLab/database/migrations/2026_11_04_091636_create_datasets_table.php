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
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('original_filename');
            $table->string('stored_path');
            $table->string('cleaned_path')->nullable();
            $table->string('file_format', 10);
            $table->string('sheet_name')->nullable();
            $table->string('encoding', 20)->nullable();
            $table->string('delimiter', 5)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('total_columns')->default(0);
            $table->string('status', 20)->default('uploaded'); // uploaded, configured, cleaned, failed
            $table->json('cleaning_log')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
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
