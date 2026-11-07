<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur "dataset publik" dihapus: guest tidak boleh melihat dataset sama sekali.
 * Dijaga dengan hasColumn agar aman baik kolom sudah pernah dibuat maupun belum.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('datasets', 'is_public')) {
            Schema::table('datasets', function (Blueprint $table) {
                $table->dropIndex(['is_public']);
                $table->dropColumn('is_public');
            });
        }
    }

    public function down(): void
    {
        // Tidak ada yang perlu dikembalikan.
    }
};
