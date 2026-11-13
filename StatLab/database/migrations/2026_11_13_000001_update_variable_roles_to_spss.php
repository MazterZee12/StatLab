<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Peran variabel diganti menjadi gaya SPSS: Input, Target, Both, None, Partition, Split.
 * Variabel baru (termasuk hasil unggahan) otomatis berperan Input.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Data lama -> peran baru. Urutan penting: "none" lama (tidak ditentukan) jadi Input dulu,
        // baru "identifier" menjadi None (dikeluarkan dari analisis).
        DB::table('dataset_columns')->whereIn('variable_role', ['none', 'independent'])->update(['variable_role' => 'input']);
        DB::table('dataset_columns')->where('variable_role', 'dependent')->update(['variable_role' => 'target']);
        DB::table('dataset_columns')->where('variable_role', 'identifier')->update(['variable_role' => 'none']);

        Schema::table('dataset_columns', function (Blueprint $table) {
            $table->string('variable_role', 20)->default('input')->change();
        });
    }

    public function down(): void
    {
        DB::table('dataset_columns')->where('variable_role', 'target')->update(['variable_role' => 'dependent']);
        DB::table('dataset_columns')->where('variable_role', 'input')->update(['variable_role' => 'independent']);
        DB::table('dataset_columns')->whereIn('variable_role', ['both', 'partition', 'split'])->update(['variable_role' => 'none']);

        Schema::table('dataset_columns', function (Blueprint $table) {
            $table->string('variable_role', 20)->default('none')->change();
        });
    }
};
