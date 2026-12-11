<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Implementasi kurikulum berstatus ACTIVE pada tahun ajaran yang sudah
 * COMPLETED/ARCHIVED → COMPLETED. Menyamakan data lama dengan aturan baru
 * (TA ditutup = kurikulumnya ikut selesai). Idempotent.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('kurikulum_tahun_ajarans as kta')
            ->join('tahun_ajarans as ta', 'ta.id', '=', 'kta.tahun_ajaran_id')
            ->whereIn('ta.status', ['completed', 'archived'])
            ->where('kta.status', 'active')
            ->update([
                'kta.status' => 'completed',
                'kta.completed_at' => now(),
                'kta.updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Tidak di-rollback: status "completed" untuk TA yang sudah tutup adalah keadaan yang benar.
    }
};