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
        Schema::create('dataset_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dataset_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('column_name');
            $table->string('detected_type', 20)->nullable();
            $table->string('assigned_type', 20)->nullable();
            $table->string('measurement_scale', 20)->nullable();
            $table->string('variable_role', 20)->default('input');
            $table->unsignedInteger('missing_count')->default(0);
            $table->unsignedInteger('unique_count')->default(0);
            $table->timestamps();

            $table->unique(['dataset_id', 'column_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dataset_columns');
    }
};
