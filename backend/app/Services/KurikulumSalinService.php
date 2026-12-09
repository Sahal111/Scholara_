<?php

namespace App\Services;

use App\Enums\StatusImplementasiKurikulum;
use App\Models\Semester;
use App\Models\TahunAjaran;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Salin implementasi kurikulum + struktur (mapel & JP) dari satu tahun ajaran
 * ke tahun ajaran lain. Hasil selalu DRAFT — tetap lewat review & persetujuan.
 *
 * Aturan:
 *  - hanya implementasi is_active = 1 di TA asal
 *  - semester dipetakan lewat nama (Ganjil/Genap); NULL tetap NULL
 *  - yang sudah ada di TA tujuan (kurikulum + semester sama) dilewati, tidak ditimpa
 *  - baris struktur dengan mapel nonaktif/terhapus tidak ikut (dilaporkan)
 *  - dry_run = pratinjau tanpa menulis apa pun
 */
class KurikulumSalinService
{
    /**
     * @param  string[]|null $implementasiUlids null/kosong = semua implementasi aktif TA asal
     * @return array{dry_run:bool, tahun_ajaran_asal:string, tahun_ajaran_tujuan:string, disalin:array, dilewati:array}
     */
    public function salinDariTahunAjaran(
        int $schoolId,
        string $asalUlid,
        string $tujuanUlid,
        ?array $implementasiUlids,
        bool $dryRun
    ): array {
        // Model ber-scope → TA sekolah lain = ModelNotFound (404)
        $asal = TahunAjaran::where('school_id', $schoolId)->where('ulid', $asalUlid)->firstOrFail();
        $tujuan = TahunAjaran::where('school_id', $schoolId)->where('ulid', $tujuanUlid)->firstOrFail();

        if ($asal->id === $tujuan->id) {
            throw new \DomainException('Tahun ajaran asal dan tujuan tidak boleh sama.');
        }

        $sumber = DB::table('kurikulum_tahun_ajarans as kta')
            ->join('kurikulums as k', 'k.id', '=', 'kta.kurikulum_id')
            ->where('kta.school_id', $schoolId)
            ->where('kta.tahun_ajaran_id', $asal->id)
            ->where('kta.is_active', true)
            ->when(!empty($implementasiUlids), fn($q) => $q->whereIn('kta.ulid', $implementasiUlids))
            ->orderBy('k.nama')
            ->get(['kta.*', 'k.nama as kurikulum_nama']);

        $semesterAsal = Semester::whereIn('id', $sumber->pluck('semester_id')->filter()->unique())
            ->pluck('nama', 'id');
        $semesterTujuan = Semester::where('tahun_ajaran_id', $tujuan->id)->pluck('id', 'nama');

        $disalin = [];
        $dilewati = [];

        $kerjakan = function () use ($sumber, $semesterAsal, $semesterTujuan, $schoolId, $asal, $tujuan, $dryRun, &$disalin, &$dilewati) {
            foreach ($sumber as $s) {
                $struktur = DB::table('kurikulum_strukturs as ks')
                    ->join('mapels as m', 'm.id', '=', 'ks.mapel_id')
                    ->where('ks.school_id', $schoolId)
                    ->where('ks.kurikulum_tahun_ajaran_id', $s->id)
                    ->get(['ks.*', DB::raw('(m.deleted_at IS NULL AND m.is_active = 1) AS mapel_ok')]);
                $layak = $struktur->filter(fn($r) => (int) $r->mapel_ok === 1);

                $info = [
                    'implementasi_ulid' => $s->ulid,
                    'kurikulum' => $s->kurikulum_nama,
                    'status_asal' => $s->status,
                    'tingkat_kelas' => $s->tingkat_kelas ? json_decode($s->tingkat_kelas, true) : null,
                    'jumlah_struktur' => $layak->count(),
                    'struktur_dilewati' => $struktur->count() - $layak->count(),
                ];

                // Pemetaan semester (nama sama di TA tujuan)
                $semesterId = null;
                if ($s->semester_id) {
                    $nama = $semesterAsal[$s->semester_id] ?? null;
                    $semesterId = $nama ? ($semesterTujuan[$nama] ?? null) : null;
                    if (!$semesterId) {
                        $dilewati[] = $info + ['alasan' => "Semester \"{$nama}\" belum ada di tahun ajaran tujuan."];
                        continue;
                    }
                }

                $sudahAda = DB::table('kurikulum_tahun_ajarans')
                    ->where('school_id', $schoolId)
                    ->where('kurikulum_id', $s->kurikulum_id)
                    ->where('tahun_ajaran_id', $tujuan->id)
                    ->when(
                        $semesterId === null,
                        fn($q) => $q->whereNull('semester_id'),
                        fn($q) => $q->where('semester_id', $semesterId)
                    )
                    ->exists();

                if ($sudahAda) {
                    $dilewati[] = $info + ['alasan' => 'Sudah terdaftar di tahun ajaran tujuan.'];
                    continue;
                }

                if (!$dryRun) {
                    $now = now();
                    $baru = DB::table('kurikulum_tahun_ajarans')->insertGetId([
                        'ulid' => (string) Str::ulid(),
                        'school_id' => $schoolId,
                        'kurikulum_id' => $s->kurikulum_id,
                        'tahun_ajaran_id' => $tujuan->id,
                        'semester_id' => $semesterId,
                        'tingkat_kelas' => $s->tingkat_kelas,
                        'catatan' => trim("Disalin dari tahun ajaran {$asal->tahun}. " . ($s->catatan ?? '')),
                        'is_active' => true,
                        'status' => StatusImplementasiKurikulum::DRAFT->value,
                        'created_by' => auth()->id(),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $baris = $layak->map(fn($r) => [
                        'ulid' => (string) Str::ulid(),
                        'school_id' => $schoolId,
                        'kurikulum_tahun_ajaran_id' => $baru,
                        'tingkat' => $r->tingkat,
                        'program_pendidikan_id' => $r->program_pendidikan_id,
                        'mapel_id' => $r->mapel_id,
                        'kelompok' => $r->kelompok,
                        'alokasi_jp_minggu' => $r->alokasi_jp_minggu,
                        'alokasi_jp_tahun' => $r->alokasi_jp_tahun,
                        'jenis_komponen' => $r->jenis_komponen,
                        'is_wajib' => $r->is_wajib,
                        'urutan_rapor' => $r->urutan_rapor,
                        'created_by' => auth()->id(),
                        'updated_by' => auth()->id(),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->values()->all();

                    foreach (array_chunk($baris, 200) as $potong) {
                        DB::table('kurikulum_strukturs')->insert($potong);
                    }
                }

                $disalin[] = $info;
            }
        };

        $dryRun ? $kerjakan() : DB::transaction($kerjakan);

        return [
            'dry_run' => $dryRun,
            'tahun_ajaran_asal' => $asal->tahun,
            'tahun_ajaran_tujuan' => $tujuan->tahun,
            'disalin' => $disalin,
            'dilewati' => $dilewati,
        ];
    }
}