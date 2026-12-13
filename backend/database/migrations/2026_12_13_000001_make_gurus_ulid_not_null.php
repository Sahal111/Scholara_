<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ULID guru menjadi identitas publik (menggantikan NUPTK di URL) → wajib terisi.
 * Saat ini 0 baris kosong; loop hanya jaring pengaman. Idempotent.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (DB::table('gurus')->whereNull('ulid')->pluck('id') as $id) {
            DB::table('gurus')->where('id', $id)->update(['ulid' => (string) Str::ulid()]);
        }

        DB::statement("ALTER TABLE gurus MODIFY ulid CHAR(26) NOT NULL COMMENT 'Public identifier — dipakai di URL, bukan id integer / NUPTK'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE gurus MODIFY ulid CHAR(26) NULL COMMENT 'Public identifier — dipakai di URL, bukan id integer / NUPTK'");
    }
};