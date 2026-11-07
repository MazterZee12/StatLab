<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Variable View" ala SPSS: tipe format, lebar, desimal, simbol mata uang,
 * serta pemetaan ke kolom di file (source_index / cleaned_index) supaya variabel
 * bisa dihapus atau ditambah tanpa mengubah file asli yang diunggah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dataset_columns', function (Blueprint $table) {
            $table->string('format_type', 20)->default('string')->after('detected_type');
            $table->unsignedSmallInteger('width')->default(8)->after('format_type');
            $table->unsignedTinyInteger('decimals')->default(0)->after('width');
            $table->string('currency_symbol', 10)->nullable()->after('decimals');

            // Indeks kolom di file asli / file hasil bersih. NULL = variabel baru (belum ada datanya).
            $table->unsignedSmallInteger('source_index')->nullable()->after('position');
            $table->unsignedSmallInteger('cleaned_index')->nullable()->after('source_index');
        });

        // --- Data lama: petakan ke skema baru -----------------------------------------------
        DB::statement('UPDATE dataset_columns SET source_index = position - 1');
        DB::statement(
            'UPDATE dataset_columns SET cleaned_index = position - 1 '
            .'WHERE dataset_id IN (SELECT id FROM datasets WHERE cleaned_path IS NOT NULL)'
        );

        // Tipe lama (numeric/categorical/date/text) -> tipe format baru.
        // Lebar dibuat longgar agar tampilan data lama tidak tiba-tiba berubah menjadi "****".
        DB::table('dataset_columns')->where('assigned_type', 'numeric')
            ->where('detected_type', 'decimal')
            ->update(['format_type' => 'numeric', 'width' => 16, 'decimals' => 2]);

        DB::table('dataset_columns')->where('assigned_type', 'numeric')
            ->where(fn ($q) => $q->where('detected_type', '!=', 'decimal')->orWhereNull('detected_type'))
            ->update(['format_type' => 'numeric', 'width' => 16, 'decimals' => 0]);

        DB::table('dataset_columns')->where('assigned_type', 'date')
            ->update(['format_type' => 'date', 'width' => 10, 'decimals' => 0]);

        DB::table('dataset_columns')->whereNotIn('assigned_type', ['numeric', 'date'])
            ->orWhereNull('assigned_type')
            ->update(['format_type' => 'string', 'width' => 255, 'decimals' => 0]);

        // Kolom yang selama ini dianalisis sebagai numerik tetap berskala Scale, supaya hasil analisis data lama
        // tidak berubah diam-diam (dulu skala Nominal/Ordinal tidak memengaruhi analisis).
        DB::table('dataset_columns')->where('assigned_type', 'numeric')
            ->update(['measurement_scale' => 'scale']);

        // Skala lama (interval/ratio) -> scale. "Scale" tidak berlaku untuk string.
        DB::table('dataset_columns')->whereIn('measurement_scale', ['interval', 'ratio'])
            ->update(['measurement_scale' => 'scale']);
        DB::table('dataset_columns')->where('format_type', 'string')->where('measurement_scale', 'scale')
            ->update(['measurement_scale' => 'nominal']);
        DB::table('dataset_columns')->whereNull('measurement_scale')
            ->update(['measurement_scale' => 'nominal']);
    }

    public function down(): void
    {
        DB::table('dataset_columns')->where('measurement_scale', 'scale')
            ->update(['measurement_scale' => 'ratio']);

        Schema::table('dataset_columns', function (Blueprint $table) {
            $table->dropColumn(['format_type', 'width', 'decimals', 'currency_symbol', 'source_index', 'cleaned_index']);
        });
    }
};
