<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kelas\AddSiswaKelasRequest;
use App\Http\Requests\Kelas\RemoveSiswaKelasRequest;
use App\Http\Requests\Kelas\StoreKelasRequest;
use App\Http\Requests\Kelas\UpdateKelasRequest;
use App\Models\Kelas;
use App\Models\RiwayatKelas;
use App\Models\TahunAjaran;
use App\Services\KurikulumService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\KurikulumPilihan;

class MasterDataKelasController extends Controller
{
    public function __construct(
        private readonly KurikulumService $kurikulumService
    ) {
    }

    private function ruangDariUlid(?string $ulid): ?\App\Models\Ruang
    {
        return $ulid ? \App\Models\Ruang::where('ulid', $ulid)->first() : null;
    }

    public function index(Request $request)
    {
        $tahunAjaranAktif = \App\Models\TahunAjaran::where('is_active', true)->value('id');
        $filterTaId = $request->tahun_ajaran_id ?? $tahunAjaranAktif;
        $perPage = min(max((int) ($request->per_page ?? 10), 1), 100);

        $kelas = Kelas::with(['wali:id,ulid,nama,nuptk', 'tahunAjaran:id,tahun', 'semester:id,nama', 'programPendidikan:id,ulid,nama,kode', 'kurikulumRef:id,ulid,nama,kode', 'ruang:id,ulid,nama,jenis'])
            ->when($filterTaId, fn($q) => $q->where('tahun_ajaran_id', $filterTaId))
            ->when($request->tingkat, fn($q) => $q->where('tingkat', $request->tingkat))
            ->when($request->semester, fn($q) => $q->whereHas('semester', fn($s) => $s->where('nama', $request->semester)))
            ->when($request->search, fn($q) => $q->where(function ($s) use ($request) {
                $s->where('nama_kelas', 'like', "%{$request->search}%");
            }))
            ->orderBy('tingkat')->orderBy('nama_kelas')
            ->paginate($perPage);

        $kelas->getCollection()->transform(function ($k) {
            $k->total_siswa = RiwayatKelas::where('kelas_id', $k->id)->aktif()->count();
            return $k;
        });

        return $this->success($kelas);
    }

    public function show($id)
    {
        $kelas = Kelas::with(['wali:id,ulid,nama,nuptk', 'tahunAjaran:id,tahun', 'semester:id,nama', 'programPendidikan:id,ulid,nama,kode', 'kurikulumRef:id,ulid,nama,kode', 'ruang:id,ulid,nama,jenis'])->findOrFail($id);

        $siswaAktif = RiwayatKelas::with('siswa')->where('kelas_id', $id)->aktif()->orderBy('no_absen')->get();
        $siswaKeluar = RiwayatKelas::with('siswa')->where('kelas_id', $id)->whereNotNull('tanggal_keluar')->orderByDesc('tanggal_keluar')->get();

        return $this->success(array_merge($kelas->toArray(), [
            'total_siswa' => $siswaAktif->count(),
            'siswas' => $siswaAktif,
            'siswa_keluar' => $siswaKeluar,
        ]));
    }

    public function store(StoreKelasRequest $request)
    {
        $tahunAjaranAktif = \App\Models\TahunAjaran::where('is_active', true)->first();

        if (!$request->tahun_ajaran_id && !$tahunAjaranAktif) {
            return $this->error('Belum ada Tahun Ajaran aktif. Silakan aktifkan Tahun Ajaran terlebih dahulu.', 'NO_ACTIVE_TAHUN_AJARAN', 422);
        }

        $pilihan = KurikulumPilihan::cari($request->kurikulum_ulid);
        $kurikulumId = $pilihan?->id ?? $this->kurikulumService->resolveIdDariLegacy($request->kurikulum);
        $kurikulumLegacy = $pilihan ? KurikulumPilihan::legacyKelas($pilihan) : $request->kurikulum;

        if ($request->program_pendidikan_id && $kurikulumId) {
            try {
                $this->kurikulumService->assertProgramKompatibel(
                    $kurikulumId,
                    (int) $request->program_pendidikan_id
                );
            } catch (\DomainException $e) {
                return $this->error($e->getMessage(), 'PROGRAM_TIDAK_KOMPATIBEL', 422);
            }
        }

        $taId = $request->tahun_ajaran_id ?? $tahunAjaranAktif->id;
        $semesterId = $request->semester_id
            ?? \App\Models\Semester::where('tahun_ajaran_id', $taId)->where('is_active', true)->value('id');

        // Kurikulum kelas harus sudah didaftarkan untuk TA ini DAN mencakup tingkat kelasnya.
        if ($kurikulumId) {
            $schoolId = app()->bound('current_school_id')
                ? app('current_school_id')
                : $request->user()->school_id;

            try {
                $this->kurikulumService->assertKurikulumTerdaftarDiTahunAjaran(
                    $kurikulumId,
                    (int) $taId,
                    (int) $schoolId,
                    $semesterId ? (int) $semesterId : null,
                    (int) $request->tingkat
                );
            } catch (\DomainException $e) {
                return $this->error($e->getMessage(), 'KURIKULUM_BELUM_TERDAFTAR', 422);
            }
        }

        $ruang = $this->ruangDariUlid($request->ruang_ulid);

        $kelas = Kelas::create([
            'tahun_ajaran_id' => $taId,
            'semester_id' => $semesterId,
            'nama_kelas' => $request->nama_kelas,
            'tingkat' => $request->tingkat,
            'program_pendidikan_id' => $request->program_pendidikan_id,
            'kurikulum' => $kurikulumLegacy,
            'kurikulum_id' => $kurikulumId,
            'wali_kelas_id' => $request->wali_kelas_id,
            'kapasitas' => $request->kapasitas,
            'ruangan' => $ruang ? mb_substr($ruang->nama, 0, 50) : $request->ruangan,
            'ruang_id' => $ruang?->id,
            'is_active' => 1,
        ]);

        return $this->created($kelas, 'Kelas berhasil ditambahkan.');
    }

    public function update(UpdateKelasRequest $request, $id)
    {
        $kelas = Kelas::findOrFail($id);

        $programId = $request->has('program_pendidikan_id')
            ? $request->program_pendidikan_id
            : $kelas->program_pendidikan_id;

        $pilihan = KurikulumPilihan::cari($request->kurikulum_ulid);

        if ($pilihan) {
            // Jalur baru: kurikulum dipilih langsung dari daftar
            $kurikulumId = $pilihan->id;
            $kurikulumLegacy = KurikulumPilihan::legacyKelas($pilihan);
        } else {
            // Jalur lama: hitung ulang hanya jika kurikulum berubah / belum terisi (jangan timpa pilihan custom)
            $kurikulumId = ($kelas->kurikulum_id === null || $request->kurikulum !== $kelas->kurikulum)
                ? $this->kurikulumService->resolveIdDariLegacy($request->kurikulum)
                : $kelas->kurikulum_id;
            $kurikulumLegacy = $request->kurikulum;
        }

        // Cek kompatibilitas hanya jika program/kurikulum BERUBAH, supaya kelas lama
        // yang datanya sudah terlanjur tidak cocok tetap bisa diedit (nama, wali, dll).
        $berubah = (int) $programId !== (int) $kelas->program_pendidikan_id
            || (int) $kurikulumId !== (int) $kelas->kurikulum_id;

        if ($programId && $kurikulumId && $berubah) {
            try {
                $this->kurikulumService->assertProgramKompatibel($kurikulumId, (int) $programId);
            } catch (\DomainException $e) {
                return $this->error($e->getMessage(), 'PROGRAM_TIDAK_KOMPATIBEL', 422);
            }
        }

        // Cek pendaftaran kurikulum hanya jika kurikulum / TA / tingkat BERUBAH,
        // supaya kelas lama yang belum terdaftar tetap bisa diedit nama/wali/kapasitasnya.
        $taId = $request->tahun_ajaran_id ?? $kelas->tahun_ajaran_id;
        $semesterId = $request->semester_id ?? $kelas->semester_id;

        // Kelas lama dengan kurikulum_id NULL hanya divalidasi bila pengguna memilih kurikulum secara eksplisit.
        $kurikulumBerubah = $kelas->kurikulum_id === null
            ? $pilihan !== null
            : (int) $kurikulumId !== (int) $kelas->kurikulum_id;

        $konteksBerubah = $kurikulumBerubah
            || (int) $taId !== (int) $kelas->tahun_ajaran_id
            || (int) $request->tingkat !== (int) $kelas->tingkat;
            
        if ($kurikulumId && $konteksBerubah) {
            $schoolId = app()->bound('current_school_id')
                ? app('current_school_id')
                : $request->user()->school_id;

            try {
                $this->kurikulumService->assertKurikulumTerdaftarDiTahunAjaran(
                    (int) $kurikulumId,
                    (int) $taId,
                    (int) $schoolId,
                    $semesterId ? (int) $semesterId : null,
                    (int) $request->tingkat
                );
            } catch (\DomainException $e) {
                return $this->error($e->getMessage(), 'KURIKULUM_BELUM_TERDAFTAR', 422);
            }
        }

        $ruangDikirim = $request->has('ruang_ulid');
        $ruang = $this->ruangDariUlid($request->ruang_ulid);

        $kelas->update([
            'tahun_ajaran_id' => $request->tahun_ajaran_id ?? $kelas->tahun_ajaran_id,
            'semester_id' => $request->semester_id ?? $kelas->semester_id,
            'nama_kelas' => $request->nama_kelas,
            'tingkat' => $request->tingkat,
            // program_pendidikan_id boleh di-null-kan (sekolah ubah jenjang kelas)
            'program_pendidikan_id' => $programId,
            'kurikulum' => $kurikulumLegacy,
            'kurikulum_id' => $kurikulumId,
            'wali_kelas_id' => $request->has('wali_kelas_id') ? $request->wali_kelas_id : $kelas->wali_kelas_id,
            'kapasitas' => $request->kapasitas ?? $kelas->kapasitas,
            'ruangan' => $ruangDikirim
                ? ($ruang ? mb_substr($ruang->nama, 0, 50) : null)
                : ($request->ruangan ?? $kelas->ruangan),
            'ruang_id' => $ruangDikirim ? $ruang?->id : $kelas->ruang_id,
            'is_active' => $request->has('is_active') ? $request->is_active : $kelas->is_active,
        ]);

        return $this->success(
            $kelas->fresh(['wali:id,ulid,nama,nuptk', 'tahunAjaran:id,tahun', 'semester:id,nama', 'programPendidikan:id,ulid,nama,kode', 'kurikulumRef:id,ulid,nama,kode', 'ruang:id,ulid,nama,jenis']),
            'Kelas berhasil diperbarui.'
        );
    }

    public function destroy($id)
    {
        $kelas = Kelas::findOrFail($id);
        $adaSiswa = RiwayatKelas::where('kelas_id', $id)->aktif()->exists();

        if ($adaSiswa) {
            return $this->error('Kelas masih memiliki siswa aktif.', 'KELAS_HAS_SISWA', 422);
        }

        $hitung = [
            'penugasan guru' => \App\Models\PlotGuruMapel::where('kelas_id', $kelas->id)->count(),
            'jadwal pelajaran' => DB::table('jadwals')->where('kelas_id', $kelas->id)->count(),
            'data absensi' => DB::table('absensis')->where('kelas_id', $kelas->id)->count(),
            'rapor' => \App\Models\Rapor::where('kelas_id', $kelas->id)->count(),
            'riwayat siswa' => RiwayatKelas::where('kelas_id', $kelas->id)->count(),
            'tugas LMS' => DB::table('assignments')->where('kelas_id', $kelas->id)->count(),
            'ujian' => DB::table('exams')->where('kelas_id', $kelas->id)->count(),
        ];
        $dipakai = array_filter($hitung, fn($n) => $n > 0);

        if ($dipakai) {
            $rincian = collect($dipakai)
                ->map(fn($n, $label) => "{$n} {$label}")
                ->implode(', ');

            return $this->error(
                "Kelas tidak bisa dihapus karena masih memiliki data terkait ({$rincian}). Nonaktifkan kelas jika sudah tidak dipakai.",
                'KELAS_DIPAKAI',
                422
            );
        }

        $kelas->delete();
        return $this->success(null, 'Kelas berhasil dihapus.');
    }

    public function dropdown()
    {
        $kelas = Kelas::where('is_active', 1)->orderBy('tingkat')->orderBy('nama_kelas')->get(['id', 'nama_kelas', 'tingkat']);
        return $this->success($kelas);
    }

    public function tahunAjaranDropdown()
    {
        $data = TahunAjaran::orderByDesc('is_active')->orderByDesc('id')
            ->get(['id', 'ulid', 'tahun', 'is_active', 'status'])
            ->each(fn($ta) => $ta->makeVisible('id'));
        return $this->success($data);
    }

    public function riwayatAkademik($id)
    {
        $kelas = Kelas::with(['wali:id,ulid,nama,nuptk,foto', 'tahunAjaran:id,tahun,is_active', 'semester:id,nama'])->findOrFail($id);

        $tahunAjaranIds = RiwayatKelas::where('kelas_id', $id)->whereNotNull('tahun_ajaran_id')->distinct()->pluck('tahun_ajaran_id');
        if ($kelas->tahun_ajaran_id && !$tahunAjaranIds->contains($kelas->tahun_ajaran_id)) {
            $tahunAjaranIds->push($kelas->tahun_ajaran_id);
        }

        $tahunAjarans = \App\Models\TahunAjaran::with('semesters')->whereIn('id', $tahunAjaranIds)->orderByDesc('id')->get();

        $riwayat = $tahunAjarans->map(function ($ta) use ($id, $kelas) {
            $wali = \App\Models\UserWaliKelas::with('guru:id,ulid,nama,nuptk,foto')->where('kelas_id', $id)->where('tahun_ajaran_id', $ta->id)->first();
            $waliNama = $wali?->guru?->nama ?? ($ta->is_active ? $kelas->wali?->nama : null);
            $jumlahSiswa = RiwayatKelas::where('kelas_id', $id)->where('tahun_ajaran_id', $ta->id)->whereNull('tanggal_keluar')->whereNotIn('jenis_perubahan', ['mutasi_keluar', 'lulus', 'nonaktif', 'meninggal'])->count();

            return [
                'tahun_ajaran_id' => $ta->id,
                'tahun_ajaran' => $ta->tahun,
                'is_active' => (bool) $ta->is_active,
                'wali_nama' => $waliNama,
                'wali_foto' => $wali?->guru?->foto,
                'jumlah_siswa' => $jumlahSiswa,
            ];
        });

        $riwayatWali = \App\Models\UserWaliKelas::with(['guru:id,ulid,nama,nuptk,foto', 'tahunAjaran:id,tahun,is_active'])->where('kelas_id', $id)->orderByDesc('tahun_ajaran_id')->get()->map(function ($w) {
            return ['guru_nama' => $w->guru?->nama, 'guru_foto' => $w->guru?->foto, 'tahun_ajaran' => $w->tahunAjaran?->tahun, 'is_active' => (bool) $w->tahunAjaran?->is_active];
        });

        return $this->success([
            'kelas' => $kelas,
            'riwayat_akademik' => $riwayat->values(),
            'riwayat_wali' => $riwayatWali->values(),
            'stats' => [
                'total_tahun' => $tahunAjaranIds->count(),
                'total_siswa_unik' => RiwayatKelas::where('kelas_id', $id)->distinct('siswa_id')->count('siswa_id'),
                'total_wali' => \App\Models\UserWaliKelas::where('kelas_id', $id)->count(),
            ],
        ]);
    }

    public function showPeriode($kelasId, $tahunAjaranId)
    {
        $kelas = Kelas::with(['wali:id,ulid,nama,nuptk', 'tahunAjaran:id,tahun', 'semester:id,nama', 'kurikulumRef:id,ulid,nama,kode'])->findOrFail($kelasId);
        $waliPeriode = \App\Models\UserWaliKelas::with('guru:id,ulid,nama,nuptk,foto')->where('kelas_id', $kelasId)->where('tahun_ajaran_id', $tahunAjaranId)->first();
        $tahunAjaran = \App\Models\TahunAjaran::with('semesters')->findOrFail($tahunAjaranId);
        $siswaList = RiwayatKelas::with(['siswa:id,nama_lengkap,nisn,jenis_kelamin,foto', 'semester:id,nama'])->where('kelas_id', $kelasId)->where('tahun_ajaran_id', $tahunAjaranId)->orderBy('no_absen')->get();

        $siswaAktif = $siswaList->whereNull('tanggal_keluar')->values();
        $siswaKeluar = $siswaList->whereNotNull('tanggal_keluar')->values();

        return $this->success([
            'kelas' => $kelas,
            'tahun_ajaran' => $tahunAjaran,
            'wali_periode' => $waliPeriode,
            'siswa_aktif' => $siswaAktif,
            'siswa_keluar' => $siswaKeluar,
            'total_siswa' => $siswaAktif->count(),
            'total_laki' => $siswaAktif->filter(fn($r) => $r->siswa?->jenis_kelamin === 'L')->count(),
            'total_perempuan' => $siswaAktif->filter(fn($r) => $r->siswa?->jenis_kelamin === 'P')->count(),
        ]);
    }

    public function tambahSiswa(AddSiswaKelasRequest $request, $id)
    {
        Kelas::findOrFail($id);

        $sudahAda = RiwayatKelas::where('kelas_id', $id)->where('siswa_id', $request->siswa_id)->aktif()->exists();
        if ($sudahAda) {
            return $this->error('Siswa sudah terdaftar di kelas ini.', 'SISWA_ALREADY_IN_KELAS', 422);
        }

        $noAbsen = (RiwayatKelas::where('kelas_id', $id)->aktif()->max('no_absen') ?? 0) + 1;
        $kelas = Kelas::find($id);

        RiwayatKelas::create([
            'siswa_id' => $request->siswa_id,
            'kelas_id' => $id,
            'nama_kelas_snapshot' => $kelas->nama_kelas,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'semester_id' => $kelas->semester_id,
            'no_absen' => $noAbsen,
            'tanggal_masuk' => now()->toDateString(),
            'jenis_perubahan' => $request->jenis_perubahan,
        ]);

        return $this->created(null, 'Siswa berhasil ditambahkan ke kelas.');
    }

    public function keluarkanSiswa(RemoveSiswaKelasRequest $request, $id, $riwayatId)
    {
        $riwayat = RiwayatKelas::where('id', $riwayatId)->where('kelas_id', $id)->firstOrFail();
        $riwayat->update([
            'tanggal_keluar' => now()->toDateString(),
            'jenis_perubahan' => $request->jenis_perubahan,
            'catatan' => $request->catatan,
        ]);

        return $this->success(null, 'Siswa berhasil dikeluarkan dari kelas.');
    }

    public function batalkanKeluar($id, $riwayatId)
    {
        $riwayat = RiwayatKelas::where('id', $riwayatId)->where('kelas_id', $id)->firstOrFail();
        $riwayat->update(['tanggal_keluar' => null, 'jenis_perubahan' => 'masuk_kembali', 'catatan' => null]);

        return $this->success(null, 'Status siswa dikembalikan ke aktif.');
    }
}