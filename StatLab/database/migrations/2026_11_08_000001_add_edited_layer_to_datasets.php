<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editor data (mengganti, menghapus, menambah sel/baris): hasil edit disimpan di salinan kerja
 * (edited_path) sehingga file asli yang diunggah tidak pernah berubah.
 * edited_index = indeks kolom variabel di salinan kerja itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('datasets', function (Blueprint $table) {
            if (! Schema::hasColumn('datasets', 'edited_path')) {
                $table->string('edited_path')->nullable()->after('cleaned_path');
            }
        });

        Schema::table('dataset_columns', function (Blueprint $table) {
            if (! Schema::hasColumn('dataset_columns', 'edited_index')) {
                $table->unsignedSmallInteger('edited_index')->nullable()->after('cleaned_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dataset_columns', function (Blueprint $table) {
            $table->dropColumn('edited_index');
        });

        Schema::table('datasets', function (Blueprint $table) {
            $table->dropColumn('edited_path');
        });
    }
};
