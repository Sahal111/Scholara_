<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Selaraskan gurus.status_aktif dengan gurus.status_keaktifan.
 * status_keaktifan = sumber kebenaran: status_aktif = 1 hanya jika 'Aktif'.
 * Idempotent. down() kosong.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('gurus')->where('status_keaktifan', 'Aktif')->update(['status_aktif' => 1]);
        DB::table('gurus')->where('status_keaktifan', '!=', 'Aktif')->update(['status_aktif' => 0]);
    }

    public function down(): void
    {
        // no-op
    }
};