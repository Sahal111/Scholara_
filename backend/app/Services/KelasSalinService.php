<?php

namespace App\Services;

use App\Models\Kelas;
use App\Models\School;
use App\Models\TahunAjaran;
use Illuminate\Support\Facades\DB;

class KelasSalinService
{
    private const ROMAWI = [
        1 => 'I',
        2 => 'II',
        3 => 'III',
        4 => 'IV',
        5 => 'V',
        6 => 'VI',
        7 => 'VII',
        8 => 'VIII',
        9 => 'IX',
        10 => 'X',
        11 => 'XI',
        12 => 'XII',
    ];

    public function __construct(private readonly KurikulumService $kurikulumService)
    {
    }

    /**
     * @param array<int, array{kelas_id:int, tingkat?:int|null, nama_kelas?:string|null}>|null $items
     */
    public function salin(
        int $schoolId,
        string $asalUlid,
        string $tujuanUlid,
        ?array $items,
        string $modeTingkat,
        bool $dryRun
    ): array {
        $asal = TahunAjaran::where('school_id', $schoolId)->where('ulid', $asalUlid)->firstOrFail();
        $tujuan = TahunAjaran::where('school_id', $schoolId)->where('ulid', $tujuanUlid)->firstOrFail();

        if ($asal->id === $tujuan->id) {
            throw new \DomainException('Tahun ajaran asal dan tujuan tidak boleh sama.');
        }

        $statusTujuan = $tujuan->status?->value ?? $tujuan->status;
        if (in_array($statusTujuan, ['completed', 'archived'], true)) {
            throw new \DomainException("Tahun ajaran tujuan ({$tujuan->tahun}) sudah selesai dan tidak bisa ditambah kelas.");
        }

        $school = School::findOrFail($schoolId);
        $tingkatBoleh = $school->tingkatKelas();

        $semesterId = DB::table('semesters')
            ->where('tahun_ajaran_id', $tujuan->id)
            ->where('is_active', true)
            ->value('id');

        $sumber = Kelas::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('tahun_ajaran_id', $asal->id)
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->when($items !== null, fn($q) => $q->whereIn('id', array_column($items, 'kelas_id')))
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get();

        $override = collect($items ?? [])->keyBy('kelas_id');

        $namaKurikulum = DB::table('kurikulums')
            ->whereIn('id', $sumber->pluck('kurikulum_id')->filter()->unique())
            ->pluck('nama', 'id');
        $namaProgram = DB::table('program_pendidikans')
            ->whereIn('id', $sumber->pluck('program_pendidikan_id')->filter()->unique())
            ->pluck('nama', 'id');

        // Nama yang sudah dipakai di TA tujuan (termasuk soft-deleted: unique index tetap berlaku).
        $namaDipakai = Kelas::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('tahun_ajaran_id', $tujuan->id)
            ->pluck('nama_kelas')
            ->map(fn($n) => mb_strtolower(trim($n)))
            ->flip()
            ->all();

        $rencana = [];
        $dilewati = [];

        foreach ($sumber as $k) {
            $o = $override->get($k->id);
            $tingkatBaru = (int) ($o['tingkat'] ?? ($modeTingkat === 'tetap' ? $k->tingkat : $k->tingkat + 1));
            $namaBaru = trim((string) ($o['nama_kelas'] ?? $this->namaUntukTingkat($k->nama_kelas, (int) $k->tingkat, $tingkatBaru)));

            $lewati = function (string $alasan) use (&$dilewati, $k) {
                $dilewati[] = [
                    'kelas_id' => $k->id,
                    'nama_kelas' => $k->nama_kelas,
                    'tingkat' => (int) $k->tingkat,
                    'alasan' => $alasan,
                ];
            };

            if (!in_array($tingkatBaru, $tingkatBoleh, true)) {
                $lewati("Tingkat {$tingkatBaru} di luar jenjang sekolah (kelas akhir / lulus).");
                continue;
            }
            if ($namaBaru === '') {
                $lewati('Nama kelas kosong.');
                continue;
            }
            if (!$k->kurikulum_id) {
                $lewati('Kelas belum punya kurikulum.');
                continue;
            }
            if (isset($namaDipakai[mb_strtolower($namaBaru)])) {
                $lewati("Nama \"{$namaBaru}\" sudah ada di tahun ajaran tujuan (atau di recycle bin).");
                continue;
            }

            try {
                $this->kurikulumService->assertKurikulumTerdaftarDiTahunAjaran(
                    (int) $k->kurikulum_id,
                    (int) $tujuan->id,
                    $schoolId,
                    $semesterId ? (int) $semesterId : null,
                    $tingkatBaru
                );
                if ($k->program_pendidikan_id) {
                    $this->kurikulumService->assertProgramKompatibel(
                        (int) $k->kurikulum_id,
                        (int) $k->program_pendidikan_id
                    );
                }
            } catch (\DomainException $e) {
                $lewati($e->getMessage());
                continue;
            }

            $namaDipakai[mb_strtolower($namaBaru)] = true;
            $rencana[] = ['kelas' => $k, 'nama' => $namaBaru, 'tingkat' => $tingkatBaru];
        }

        $disalin = [];
        $simpan = function () use ($rencana, $schoolId, $tujuan, $semesterId, $namaKurikulum, $namaProgram, $dryRun, &$disalin) {
            foreach ($rencana as $r) {
                /** @var Kelas $k */
                $k = $r['kelas'];

                if (!$dryRun) {
                    Kelas::create([
                        'school_id' => $schoolId,
                        'tahun_ajaran_id' => $tujuan->id,
                        'semester_id' => $semesterId,
                        'nama_kelas' => $r['nama'],
                        'tingkat' => $r['tingkat'],
                        'program_pendidikan_id' => $k->program_pendidikan_id,
                        'kurikulum' => $k->getRawOriginal('kurikulum'),
                        'kurikulum_id' => $k->kurikulum_id,
                        'wali_kelas_id' => null,
                        'kapasitas' => $k->kapasitas,
                        'ruangan' => $k->ruangan,
                        'ruang_id' => $k->ruang_id,
                        'is_active' => true,
                    ]);
                }

                $disalin[] = [
                    'kelas_id' => $k->id,
                    'nama_asal' => $k->nama_kelas,
                    'nama_tujuan' => $r['nama'],
                    'tingkat_asal' => (int) $k->tingkat,
                    'tingkat_tujuan' => $r['tingkat'],
                    'kurikulum' => $namaKurikulum[$k->kurikulum_id] ?? '-',
                    'program' => $namaProgram[$k->program_pendidikan_id] ?? null,
                ];
            }
        };

        $dryRun ? $simpan() : DB::transaction($simpan);

        return [
            'dry_run' => $dryRun,
            'tahun_ajaran_asal' => $asal->tahun,
            'tahun_ajaran_tujuan' => $tujuan->tahun,
            'disalin' => $disalin,
            'dilewati' => $dilewati,
        ];
    }

    /** "10 IPS 1" → "11 IPS 1", "X IPA 2" → "XI IPA 2". Tanpa angka/romawi di awal → tidak berubah. */
    private function namaUntukTingkat(string $nama, int $lama, int $baru): string
    {
        if ($lama === $baru || !isset(self::ROMAWI[$baru])) {
            return $nama;
        }

        if (preg_match('/^(\s*)(\d{1,2})(?!\d)/u', $nama, $m) && (int) $m[2] === $lama) {
            return $m[1] . $baru . substr($nama, strlen($m[0]));
        }

        if (preg_match('/^(\s*)(XII|XI|X|IX|VIII|VII|VI|IV|V|III|II|I)(?![A-Za-z])/iu', $nama, $m)) {
            $nilai = array_search(strtoupper($m[2]), self::ROMAWI, true);
            if ($nilai === $lama) {
                $baruRomawi = self::ROMAWI[$baru];
                $baruRomawi = ctype_lower($m[2]) ? strtolower($baruRomawi) : $baruRomawi;
                return $m[1] . $baruRomawi . substr($nama, strlen($m[0]));
            }
        }

        return $nama;
    }
}