<?php

namespace App\Http\Controllers\MasterData\Guru;

use App\Http\Controllers\Controller;
use App\Http\Requests\Guru\StorePenugasanRequest;
use App\Http\Requests\Guru\UpdateAdministrasiRequest;
use App\Models\Guru;
use App\Models\JadwalPelajaran;
use App\Models\PlotGuruMapel;
use Illuminate\Http\JsonResponse;

class GuruAdministrasiController extends Controller
{
    // ── ADMINISTRASI (Rekening, BPJS, Tunjangan) ──────────────────────────────

    public function getAdministrasi($nuptk): JsonResponse
    {
        $guru = Guru::where('nuptk', $nuptk)->firstOrFail();

        return $this->success($guru->rekenings);
    }

    public function updateAdministrasi(UpdateAdministrasiRequest $request, $nuptk): JsonResponse
    {
        $guru = Guru::where('nuptk', $nuptk)->firstOrFail();

        $rekening = $guru->rekenings()->updateOrCreate(
            ['guru_id' => $guru->id, 'is_primary' => 1],
            $request->only([
                'nama_bank',
                'no_rekening',
                'atas_nama',
                'cabang',
                'npwp',
                'no_bpjs_kesehatan',
                'no_bpjs_ketenagakerjaan',
                'gaji_pokok',
                'tunjangan_fungsional',
                'tunjangan_profesi',
            ])
        );

        return $this->success($rekening, 'Data administrasi diperbarui.');
    }

    // ── PENUGASAN (Plot Guru Mapel) ────────────────────────────────────────────

    public function getPenugasan($nuptk): JsonResponse
    {
        $guru = Guru::where('nuptk', $nuptk)->firstOrFail();

        $data = $guru->plotGuruMapels()
            ->with([
                'mapel:id,kode,nama_mapel,kelompok',
                'kelas:id,nama_kelas,tingkat',
                'tahunAjaran:id,tahun',
                'semester:id,nama',
            ])
            ->orderByDesc('tahun_ajaran_id')
            ->get();

        return $this->success($data);
    }

    
    
    public function storePenugasan(StorePenugasanRequest $request, $nuptk): JsonResponse
    {
        $guru = Guru::where('nuptk', $nuptk)->firstOrFail();

        // Ketiganya lewat model ber-scope → 404 bila milik sekolah lain
        $kelas = \App\Models\Kelas::findOrFail($request->kelas_id);
        $mapel = \App\Models\MataPelajaran::findOrFail($request->mapel_id);
        $semester = \App\Models\Semester::findOrFail($request->semester_id);

        if ((int) $semester->tahun_ajaran_id !== (int) $kelas->tahun_ajaran_id) {
            return $this->error('Semester tidak termasuk dalam tahun ajaran kelas ini.', 'SEMESTER_TIDAK_SESUAI', 422);
        }

        // Sumber kebenaran sama dengan dropdown di UI: struktur kurikulum AKTIF kelas ini.
        // Longgar bila kelas belum punya struktur aktif (hasil = katalog) atau struktur tingkat ini kosong.
        $cakupan = app(\App\Services\KurikulumStrukturService::class)->mapelUntukKelas($kelas);

        if ($cakupan['sumber'] === 'struktur' && $cakupan['mapel'] !== []) {
            $idDiizinkan = array_column($cakupan['mapel'], 'mapel_id');

            if (!in_array((int) $mapel->id, $idDiizinkan, true)) {
                return $this->error(
                    "Mata pelajaran \"{$mapel->nama_mapel}\" tidak ada dalam struktur kurikulum kelas " .
                    "{$kelas->nama_kelas} (tingkat {$kelas->tingkat}). " .
                    "Tambahkan dulu ke struktur kurikulum tahun ajaran.",
                    'MAPEL_TIDAK_DALAM_STRUKTUR',
                    422
                );
            }
        }

        $exists = PlotGuruMapel::where('guru_id', $guru->id)
            ->where('mapel_id', $mapel->id)
            ->where('kelas_id', $kelas->id)
            ->where('semester_id', $semester->id)
            ->exists();

        if ($exists) {
            return $this->conflict('Penugasan ini sudah ada untuk semester yang dipilih.');
        }

        $plot = PlotGuruMapel::create([
            'guru_id' => $guru->id,
            'mapel_id' => $mapel->id,
            'kelas_id' => $kelas->id,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id, // dari kelas, bukan dari request
            'semester_id' => $semester->id,
            'beban_jam' => $request->beban_jam ?? 0,
            'is_active' => true,
        ]);

        return $this->created(
            $plot->load([
                'mapel:id,kode,nama_mapel,kelompok',
                'kelas:id,nama_kelas,tingkat',
                'tahunAjaran:id,tahun',
                'semester:id,nama',
            ]),
            'Penugasan berhasil ditambahkan.'
        );
    }

    public function destroyPenugasan($nuptk, $id): JsonResponse
    {
        $guru = Guru::where('nuptk', $nuptk)->firstOrFail();
        $plot = $guru->plotGuruMapels()->findOrFail($id);

        JadwalPelajaran::where('plot_id', $plot->id)->delete();
        $plot->delete();

        return $this->success(message: 'Penugasan dihapus beserta jadwalnya.');
    }
}