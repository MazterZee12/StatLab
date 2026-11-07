<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Nama disimpan terpisah agar riwayat tetap terbaca setelah dataset dihapus.
            $table->foreignId('dataset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dataset_name');
            $table->string('action', 20); // uploaded, configured, cleaned, deleted
            $table->string('description')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['dataset_id', 'created_at']);
        });

        // Isi riwayat awal dari dataset yang sudah ada, supaya tidak kosong.
        DB::table('datasets')->orderBy('id')->each(function ($dataset) {
            DB::table('activities')->insert([
                'user_id' => $dataset->user_id,
                'dataset_id' => $dataset->id,
                'dataset_name' => $dataset->name,
                'action' => 'uploaded',
                'description' => $dataset->original_filename,
                'created_at' => $dataset->created_at,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
