<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulihkan gurus.nuptk menjadi plaintext.
 *
 * Alasan: NUPTK dipakai sebagai kunci pencarian dan parameter rute
 * (Guru::where('nuptk', ...)). Enkripsi Laravel memakai IV acak sehingga
 * pencarian tidak pernah cocok untuk baris terenkripsi, dan unique index
 * uq_gurus_nuptk tidak berarti. Kolom lain (nik, nip, no_kk) tetap terenkripsi.
 *
 * Aman dijalankan berulang (hanya menyentuh baris berawalan "eyJ").
 * Baris yang gagal didekripsi, atau yang hasil dekripsinya bentrok dengan
 * NUPTK lain, DILEWATI dan dicatat di log, bukan menggagalkan migrasi.
 *
 * down() sengaja kosong: mengenkripsi ulang akan mengembalikan bug pencarian.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('gurus') || !Schema::hasColumn('gurus', 'nuptk')) {
            return;
        }

        // DB facade: melewati global scope tenant dan cast model, termasuk baris soft-deleted.
        $rows = DB::table('gurus')
            ->where('nuptk', 'like', 'eyJ%')
            ->select('id', 'school_id', 'nuptk')
            ->get();

        foreach ($rows as $row) {
            try {
                $plain = trim(Crypt::decryptString($row->nuptk));
            } catch (DecryptException) {
                Log::warning('decrypt_gurus_nuptk: gagal dekripsi, dilewati.', ['guru_id' => $row->id]);
                continue;
            }

            if ($plain === '') {
                $plain = null;
            }

            if ($plain !== null) {
                $bentrok = DB::table('gurus')
                    ->where('nuptk', $plain)
                    ->where('id', '!=', $row->id)
                    ->exists();

                if ($bentrok) {
                    Log::warning('decrypt_gurus_nuptk: NUPTK bentrok dengan guru lain, dilewati.', [
                        'guru_id' => $row->id,
                        'school_id' => $row->school_id,
                    ]);
                    continue;
                }
            }

            DB::table('gurus')->where('id', $row->id)->update(['nuptk' => $plain]);
        }
    }

    public function down(): void
    {
        // Tidak di-rollback.
    }
};