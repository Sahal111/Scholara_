<?php

namespace App\Services;

use App\Models\Kurikulum;
use App\Models\KurikulumKomponenNilai;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Models\ActivityLog;

/**
 * Service untuk manajemen Kurikulum.
 *
 * Business rules:
 *   - Kurikulum platform (school_id NULL) hanya bisa dikelola super admin
 *   - Setiap sekolah bisa tambah kurikulum custom (school_id = sekolah tersebut)
 *   - Hanya SATU is_platform_default = true per jenis (nasional, internasional, dll)
 *   - Kurikulum yang sudah dipakai kelas atau mapel TIDAK bisa dinonaktifkan/dihapus
 *   - Sekolah mendapat akses ke platform defaults + custom mereka sendiri
 */
class KurikulumService
{
    /**
     * Daftar kurikulum yang tersedia untuk sekolah tertentu (platform + custom).
     * Digunakan di dropdown pilih kurikulum kelas.
     */
    public function availableForSchool(int $schoolId, array $filters = []): LengthAwarePaginator
    {
        $paginator = Kurikulum::availableForSchool($schoolId)
            ->when(
                isset($filters['is_active']),
                fn($q) => $q->where('is_active', (bool) $filters['is_active'])
            )
            ->when(
                $filters['search'] ?? null,
                fn($q, $s) => $q->where(
                    fn($sub) => $sub
                        ->where('nama', 'like', "%{$s}%")
                        ->orWhere('kode', 'like', "%{$s}%")
                )
            )
            ->when(
                $filters['jenis'] ?? null,
                fn($q, $j) => $q->where('jenis', $j)
            )
            ->when($filters['sumber'] ?? null, function ($q, $s) use ($schoolId) {
                return $s === 'platform'
                    ? $q->whereNull('school_id')
                    : ($s === 'sekolah' ? $q->where('school_id', $schoolId) : $q);
            })
            ->with('komponenNilais')
            ->orderByRaw('school_id IS NULL DESC')
            ->orderBy('tahun_berlaku', 'desc')
            ->paginate($filters['per_page'] ?? 15);

        // Status pemakaian tiap kurikulum di tahun ajaran aktif sekolah ini.
        $urut = ['active' => 5, 'approved' => 4, 'under_review' => 3, 'draft' => 2, 'completed' => 1];

        $statusMap = DB::table('kurikulum_tahun_ajarans as kta')
            ->join('tahun_ajarans as ta', 'ta.id', '=', 'kta.tahun_ajaran_id')
            ->where('kta.school_id', $schoolId)
            ->whereIn('kta.kurikulum_id', $paginator->getCollection()->pluck('id'))
            ->get(['kta.kurikulum_id', 'kta.status', 'ta.tahun'])
            ->groupBy('kurikulum_id');

        $paginator->getCollection()->transform(function ($k) use ($statusMap, $urut) {
            $rows = $statusMap->get($k->id);
            $terbaik = $rows
                ? $rows->sortByDesc(fn($r) => $urut[$r->status] ?? 0)->first()
                : null;
            $k->implementasi_status = $terbaik?->status;
            $k->implementasi_tahun_ajaran = $terbaik?->tahun;
            return $k;
        });

        return $paginator;
    }

    /**
     * Dropdown ringan — hanya id, ulid, nama, kode — untuk pilihan di form kelas/mapel.
     */
    public function dropdownForSchool(int $schoolId): Collection
    {
        return Kurikulum::availableForSchool($schoolId)
            ->aktif()
            ->masihBerlaku()
            ->select('id', 'ulid', 'nama', 'kode', 'jenis', 'tahun_berlaku', 'school_id')
            ->orderByRaw('school_id IS NULL DESC')
            ->orderBy('tahun_berlaku', 'desc')
            ->get()
            ->map(fn($k) => [
                'ulid' => $k->ulid,
                'nama' => $k->nama,
                'kode' => $k->kode,
                'jenis' => $k->jenis,
                'jenis_label' => $k->jenis_label,
                'tahun_berlaku' => $k->tahun_berlaku,
                'is_platform' => $k->is_platform,
            ]);
    }

    /**
     * Detail kurikulum beserta komponen nilainya.
     */
    public function findByUlid(string $ulid, int $schoolId): Kurikulum
    {
        return Kurikulum::availableForSchool($schoolId)
            ->where('ulid', $ulid)
            ->with(['komponenNilais' => fn($q) => $q->aktif()->orderBy('urutan')])
            ->firstOrFail();
    }

    /**
     * Buat kurikulum custom untuk sekolah.
     * Kurikulum platform (school_id NULL) hanya bisa dibuat via Platform Admin.
     */
    public function createForSchool(int $schoolId, array $data): Kurikulum
    {
        return DB::transaction(function () use ($schoolId, $data) {
            $kurikulum = Kurikulum::create([
                ...$data,
                'school_id' => $schoolId,
                'is_platform_default' => false,
            ]);

            if (!empty($data['komponen_nilais'])) {
                $this->syncKomponenNilais($kurikulum, $schoolId, $data['komponen_nilais']);
            }

            return $kurikulum->load('komponenNilais');
        });
    }

    /**
     * Salin kurikulum platform jadi kurikulum milik sekolah (bisa diubah bebas).
     * Komponen nilai ikut disalin; struktur mapel tidak.
     */
    public function salinDariPlatform(string $ulid, int $schoolId): Kurikulum
    {
        $sumber = Kurikulum::platformDefaults()
            ->where('ulid', $ulid)
            ->with('komponenNilais')
            ->firstOrFail();

        // Maks 30 karakter di kolom kode: 22 + "-SEK" + "-99" masih muat.
        $dasar = Str::limit($sumber->kode, 22, '') . '-SEK';
        $kode = $dasar;
        $i = 2;
        while (Kurikulum::forSchool($schoolId)->withTrashed()->where('kode', $kode)->exists()) {
            $kode = $dasar . '-' . $i++;
        }

        return DB::transaction(function () use ($sumber, $schoolId, $kode) {
            $salinan = $this->createForSchool($schoolId, [
                'nama' => Str::limit($sumber->nama, 88, '') . ' (Salinan)',
                'kode' => $kode,
                'tahun_berlaku' => $sumber->tahun_berlaku,
                'tahun_berakhir' => $sumber->tahun_berakhir,
                'jenis' => $sumber->jenis,
                'penerbit' => $sumber->penerbit,
                'deskripsi' => $sumber->deskripsi,
                'metadata' => $sumber->metadata,
                'is_active' => true,
                'komponen_nilais' => $sumber->komponenNilais
                    ->where('is_active', true)
                    ->map(fn($k) => $k->only(['nama', 'kode', 'kategori', 'bobot_persen', 'urutan', 'is_wajib']))
                    ->values()
                    ->all(),
            ]);

            // Warisi aturan jenis program dari sumber.
            $now = now();
            $rows = DB::table('kurikulum_jenis_programs')
                ->where('kurikulum_id', $sumber->id)
                ->where('is_active', true)
                ->get(['jenis_program', 'catatan'])
                ->map(fn($r) => [
                    'kurikulum_id' => $salinan->id,
                    'jenis_program' => $r->jenis_program,
                    'catatan' => $r->catatan,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

            if ($rows) {
                DB::table('kurikulum_jenis_programs')->insert($rows);
            }

            return $salinan;
        });
    }

    /**
     * Update kurikulum custom milik sekolah.
     * Hanya bisa update kurikulum milik sekolah sendiri (bukan platform defaults).
     */
    public function updateForSchool(string $ulid, int $schoolId, array $data): Kurikulum
    {
        $kurikulum = Kurikulum::forSchool($schoolId)
            ->where('ulid', $ulid)
            ->firstOrFail();

        DB::transaction(function () use ($kurikulum, $schoolId, $data) {
            $kurikulum->update($data);

            if (isset($data['komponen_nilais'])) {
                $this->syncKomponenNilais($kurikulum, $schoolId, $data['komponen_nilais']);
            }
        });

        return $kurikulum->fresh(['komponenNilais']);
    }

    /**
     * Nonaktifkan kurikulum (soft approach — tidak hapus).
     *
     * BUG 5 FIX: cek pemakaian di mapels juga, tidak hanya kelas.
     * Sebelumnya hanya cek kelas, tapi kurikulum yang masih dipakai mapel
     * juga tidak boleh dinonaktifkan.
     */
    public function deactivate(string $ulid, int $schoolId): void
    {
        $kurikulum = Kurikulum::forSchool($schoolId)
            ->where('ulid', $ulid)
            ->firstOrFail();

        $kelasCount = $kurikulum->kelas()->count();
        if ($kelasCount > 0) {
            throw new \DomainException(
                "Kurikulum \"{$kurikulum->nama}\" masih digunakan oleh {$kelasCount} kelas. " .
                "Ganti kurikulum kelas tersebut terlebih dahulu."
            );
        }

        // BUG 5 FIX: tambah cek mapels (konsisten dengan delete())
        $mapelCount = $kurikulum->mapels()->count();
        if ($mapelCount > 0) {
            throw new \DomainException(
                "Kurikulum \"{$kurikulum->nama}\" masih digunakan oleh {$mapelCount} mata pelajaran. " .
                "Ganti kurikulum mata pelajaran tersebut terlebih dahulu."
            );
        }

        $kurikulum->update(['is_active' => false]);
    }

    /**
     * Aktifkan kembali kurikulum yang sebelumnya dinonaktifkan.
     */
    public function activate(string $ulid, int $schoolId): void
    {
        $kurikulum = Kurikulum::forSchool($schoolId)
            ->where('ulid', $ulid)
            ->firstOrFail();

        $kurikulum->update(['is_active' => true]);
    }

    /**
     * Daftar kurikulum yang sudah dihapus (recycle bin) — hanya milik sekolah.
     */
    public function trash(int $schoolId, array $filters = []): LengthAwarePaginator
    {
        return Kurikulum::onlyTrashed()
            ->where('school_id', $schoolId)
            ->when(
                $filters['search'] ?? null,
                fn($q, $s) => $q->where(
                    fn($sub) => $sub
                        ->where('nama', 'like', "%{$s}%")
                        ->orWhere('kode', 'like', "%{$s}%")
                )
            )
            ->orderBy('deleted_at', 'desc')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Pulihkan kurikulum dari recycle bin.
     */
    public function restore(string $ulid, int $schoolId): Kurikulum
    {
        $kurikulum = Kurikulum::onlyTrashed()
            ->where('ulid', $ulid)
            ->where('school_id', $schoolId)
            ->firstOrFail();

        $kurikulum->restore();

        return $kurikulum->fresh();
    }

    /**
     * Hapus permanen — hanya jika tidak ada kelas atau mapel yang pakai.
     */
    public function delete(string $ulid, int $schoolId): void
    {
        $kurikulum = Kurikulum::forSchool($schoolId)
            ->where('ulid', $ulid)
            ->firstOrFail();

        $kelasCount = $kurikulum->kelas()->count();
        if ($kelasCount > 0) {
            throw new \DomainException(
                "Kurikulum \"{$kurikulum->nama}\" tidak bisa dihapus karena masih digunakan oleh {$kelasCount} kelas."
            );
        }

        $mapelCount = $kurikulum->mapels()->count();
        if ($mapelCount > 0) {
            throw new \DomainException(
                "Kurikulum \"{$kurikulum->nama}\" tidak bisa dihapus karena masih digunakan oleh {$mapelCount} mata pelajaran."
            );
        }

        $tahunAjaranCount = DB::table('kurikulum_tahun_ajarans')
            ->where('kurikulum_id', $kurikulum->id)
            ->where('is_active', true)
            ->count();
        if ($tahunAjaranCount > 0) {
            throw new \DomainException(
                "Kurikulum \"{$kurikulum->nama}\" tidak bisa dihapus karena masih terdaftar di {$tahunAjaranCount} tahun ajaran."
            );
        }

        DB::transaction(function () use ($kurikulum) {
            $kurikulum->komponenNilais()->delete();
            $kurikulum->delete();
        });
    }

    /**
     * Validasi apakah kombinasi kurikulum + program_pendidikan valid.
     * Aturan dibaca dari `kurikulum_jenis_programs` (per JENIS program).
     *
     * CATATAN: belum dipanggil dari mana pun — akan dipasang di Kelas pada tahap
     * berikutnya, setelah backfill implementasi kurikulum berjalan.
     *
     * @throws \DomainException jika tidak kompatibel
     */
    public function assertProgramKompatibel(int $kurikulumId, int $programPendidikanId): void
    {
        $program = \App\Models\ProgramPendidikan::find($programPendidikanId);

        // Kurikulum tanpa aturan di matriks (mis. custom sekolah) tidak membatasi program.
        $punyaAturan = DB::table('kurikulum_jenis_programs')
            ->where('kurikulum_id', $kurikulumId)
            ->where('is_active', true)
            ->exists();

        if ($program !== null && !$punyaAturan) {
            return;
        }

        $kompatibel = $program !== null
            && DB::table('kurikulum_jenis_programs')
                ->where('kurikulum_id', $kurikulumId)
                ->where('jenis_program', $program->jenis)
                ->where('is_active', true)
                ->exists();

        if (!$kompatibel) {
            $kurikulum = Kurikulum::find($kurikulumId);

            throw new \DomainException(
                "Program \"{$program?->nama}\" tidak kompatibel dengan kurikulum \"{$kurikulum?->nama}\". " .
                "Pilih kombinasi yang valid atau tambahkan kompatibilitas terlebih dahulu."
            );
        }
    }

    /**
     * Validasi apakah kurikulum terdaftar untuk tahun ajaran (dan semester) tertentu.
     * Dipakai oleh KelasService saat assign kurikulum ke kelas.
     *
     * @throws \DomainException jika belum didaftarkan
     */
    public function assertKurikulumTerdaftarDiTahunAjaran(
        int $kurikulumId,
        int $tahunAjaranId,
        int $schoolId,
        ?int $semesterId = null,
        ?int $tingkat = null
    ): void {
        $query = \DB::table('kurikulum_tahun_ajarans')
            ->where('school_id', $schoolId)
            ->where('kurikulum_id', $kurikulumId)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('is_active', true);

        $query->where(function ($q) use ($semesterId) {
            $q->whereNull('semester_id');
            if ($semesterId) {
                $q->orWhere('semester_id', $semesterId);
            }
        });

        $pivot = $query->first();

        if (!$pivot) {
            $kurikulum = Kurikulum::find($kurikulumId);
            $tahunAjaran = \App\Models\TahunAjaran::find($tahunAjaranId);

            throw new \DomainException(
                "Kurikulum \"{$kurikulum?->nama}\" belum didaftarkan untuk tahun ajaran " .
                "\"{$tahunAjaran?->tahun}\". Daftarkan dulu di pengaturan kurikulum tahun ajaran."
            );
        }

        if ($tingkat && $pivot->tingkat_kelas) {
            $tingkatYangBoleh = json_decode($pivot->tingkat_kelas, true) ?? [];
            if (!empty($tingkatYangBoleh) && !in_array($tingkat, $tingkatYangBoleh)) {
                $kurikulum = Kurikulum::find($kurikulumId);
                throw new \DomainException(
                    "Kurikulum \"{$kurikulum?->nama}\" hanya berlaku untuk tingkat " .
                    implode(', ', $tingkatYangBoleh) . ". Kelas tingkat {$tingkat} tidak termasuk."
                );
            }
        }
    }

    // /**
    //  * Pastikan mapel termasuk struktur kurikulum kelas (tingkat + program) pada TA kelas tsb.
    //  * Longgar (lolos) bila: kelas belum punya kurikulum, implementasinya belum terdaftar,
    //  * atau struktur untuk tingkat itu belum diisi — supaya data lama tidak terblokir.
    //  *
    //  * @throws \DomainException
    //  */
    // public function assertMapelDalamStrukturKelas(\App\Models\Kelas $kelas, int $mapelId, ?int $semesterId = null): void
    // {
    //     if (!$kelas->kurikulum_id) {
    //         return;
    //     }

    //     $implIds = DB::table('kurikulum_tahun_ajarans')
    //         ->where('school_id', $kelas->school_id)
    //         ->where('kurikulum_id', $kelas->kurikulum_id)
    //         ->where('tahun_ajaran_id', $kelas->tahun_ajaran_id)
    //         ->where('is_active', true)
    //         ->where(function ($q) use ($semesterId) {
    //             $q->whereNull('semester_id');
    //             if ($semesterId) {
    //                 $q->orWhere('semester_id', $semesterId);
    //             }
    //         })
    //         ->pluck('id');

    //     if ($implIds->isEmpty()) {
    //         return;
    //     }

    //     $baseQuery = fn() => DB::table('kurikulum_strukturs')
    //         ->whereIn('kurikulum_tahun_ajaran_id', $implIds)
    //         ->where('tingkat', $kelas->tingkat);

    //     if (!$baseQuery()->exists()) {
    //         return; // struktur tingkat ini belum diisi
    //     }

    //     $cocok = $baseQuery()
    //         ->where('mapel_id', $mapelId)
    //         ->where(function ($q) use ($kelas) {
    //             $q->whereNull('program_pendidikan_id');
    //             if ($kelas->program_pendidikan_id) {
    //                 $q->orWhere('program_pendidikan_id', $kelas->program_pendidikan_id);
    //             }
    //         })
    //         ->exists();

    //     if (!$cocok) {
    //         $mapel = \App\Models\MataPelajaran::find($mapelId);

    //         throw new \DomainException(
    //             "Mata pelajaran \"{$mapel?->nama_mapel}\" tidak ada dalam struktur kurikulum kelas " .
    //             "{$kelas->nama_kelas} (tingkat {$kelas->tingkat}). " .
    //             "Tambahkan dulu ke struktur kurikulum tahun ajaran."
    //         );
    //     }
    // }

    
    // ── Manajemen Pivot Tahun Ajaran ─────────────────────────────────────────

    /**
     * Daftarkan kurikulum ke tahun ajaran sekolah.
     * Dipanggil dari KurikulumController::daftarkanKeTahunAjaran().
     */
    public function daftarkanKeTahunAjaran(int $schoolId, array $data): array
    {
        $kurikulum = Kurikulum::availableForSchool($schoolId)
            ->where('id', $data['kurikulum_id'])
            ->firstOrFail();

        $tahunAjaran = \App\Models\TahunAjaran::where('school_id', $schoolId)
            ->where('id', $data['tahun_ajaran_id'])
            ->firstOrFail();

        $tingkat = $this->normalisasiTingkat($schoolId, $data['tingkat_kelas'] ?? []);

        \DB::table('kurikulum_tahun_ajarans')->insertOrIgnore([
            'ulid' => (string) \Illuminate\Support\Str::ulid(),
            'school_id' => $schoolId,
            'kurikulum_id' => $kurikulum->id,
            'tahun_ajaran_id' => $tahunAjaran->id,
            'semester_id' => $data['semester_id'] ?? null,
            'tingkat_kelas' => json_encode($tingkat),
            'catatan' => $data['catatan'] ?? null,
            'is_active' => true,
            'created_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->peringatanBentrokTingkat($schoolId, $tahunAjaran->id, $kurikulum->id, $tingkat);
    }

    /**
     * Peringatan (bukan blokir): tingkat yang sama sudah terdaftar di kurikulum lain
     * pada tahun ajaran ini. Penolakan tegas tetap terjadi saat AKTIVASI.
     *
     * @return string[]
     */
    private function peringatanBentrokTingkat(int $schoolId, int $tahunAjaranId, int $kurikulumId, array $tingkat): array
    {
        $lain = \DB::table('kurikulum_tahun_ajarans as kta')
            ->join('kurikulums as k', 'k.id', '=', 'kta.kurikulum_id')
            ->where('kta.school_id', $schoolId)
            ->where('kta.tahun_ajaran_id', $tahunAjaranId)
            ->where('kta.kurikulum_id', '!=', $kurikulumId)
            ->whereIn('kta.status', ['draft', 'under_review', 'approved', 'active'])
            ->get(['k.nama', 'kta.status', 'kta.tingkat_kelas']);

        $pesan = [];
        foreach ($lain as $o) {
            $tingkatLain = $o->tingkat_kelas ? json_decode($o->tingkat_kelas, true) : null;
            $sama = $tingkatLain ? array_values(array_intersect($tingkat, $tingkatLain)) : $tingkat;

            if ($sama !== []) {
                $pesan[] = 'Tingkat ' . implode(', ', $sama) . " juga terdaftar di \"{$o->nama}\" ({$o->status}). "
                    . 'Satu tingkat hanya boleh punya satu kurikulum aktif.';
            }
        }

        return $pesan;
    }

    /** Kosong = semua tingkat SEKOLAH ini (bukan 1–12). Tingkat di luar jenjang ditolak. */
    private function normalisasiTingkat(int $schoolId, array $input): array
    {
        $tingkatSekolah = \App\Models\School::findOrFail($schoolId)->tingkatKelas();
        $tingkat = array_values(array_unique(array_map('intval', $input)));
        sort($tingkat);

        if ($tingkat === []) {
            return $tingkatSekolah;
        }

        if (($luar = array_diff($tingkat, $tingkatSekolah)) !== []) {
            throw new \DomainException(
                'Tingkat ' . implode(', ', $luar) . ' tidak sesuai jenjang sekolah ini (Kelas '
                . min($tingkatSekolah) . '–' . max($tingkatSekolah) . ').'
            );
        }

        return $tingkat;
    }

    /** Kunci baris implementasi; hanya DRAFT yang boleh diubah/dihapus. */
    private function implementasiDraft(int $schoolId, string $ulid, string $aksi): object
    {
        $impl = DB::table('kurikulum_tahun_ajarans')
            ->where('school_id', $schoolId)
            ->where('ulid', $ulid)
            ->lockForUpdate()
            ->first();

        if (!$impl) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Implementasi kurikulum tidak ditemukan.');
        }

        if ($impl->status !== 'draft') {
            throw new \DomainException("Hanya implementasi berstatus Draft yang bisa {$aksi}.");
        }

        return $impl;
    }

    /**
     * Ubah tingkat & catatan implementasi (DRAFT saja).
     *
     * @return string[] peringatan bentrok tingkat
     */
    public function ubahImplementasi(int $schoolId, string $ulid, array $data): array
    {
        return DB::transaction(function () use ($schoolId, $ulid, $data) {
            $impl = $this->implementasiDraft($schoolId, $ulid, 'diubah');
            $tingkat = $this->normalisasiTingkat($schoolId, $data['tingkat_kelas'] ?? []);

            $terpakai = DB::table('kurikulum_strukturs')
                ->where('kurikulum_tahun_ajaran_id', $impl->id)
                ->whereNotIn('tingkat', $tingkat)
                ->distinct()
                ->pluck('tingkat')
                ->all();

            if ($terpakai !== []) {
                throw new \DomainException(
                    'Tingkat ' . implode(', ', $terpakai) . ' sudah punya struktur mapel. '
                    . 'Hapus strukturnya dulu sebelum mengeluarkan tingkat ini.'
                );
            }

            DB::table('kurikulum_tahun_ajarans')->where('id', $impl->id)->update([
                'tingkat_kelas' => json_encode($tingkat),
                'catatan' => $data['catatan'] ?? null,
                'updated_at' => now(),
            ]);

            ActivityLog::log('update', 'kurikulum_implementasi', (int) $impl->id, 'Tingkat/catatan implementasi kurikulum diubah.');

            return $this->peringatanBentrokTingkat($schoolId, (int) $impl->tahun_ajaran_id, (int) $impl->kurikulum_id, $tingkat);
        });
    }

    /** Hapus implementasi DRAFT yang strukturnya sudah kosong. */
    public function hapusImplementasi(int $schoolId, string $ulid): void
    {
        DB::transaction(function () use ($schoolId, $ulid) {
            $impl = $this->implementasiDraft($schoolId, $ulid, 'dihapus');

            $jumlah = DB::table('kurikulum_strukturs')
                ->where('kurikulum_tahun_ajaran_id', $impl->id)
                ->count();

            if ($jumlah > 0) {
                throw new \DomainException(
                    "Implementasi ini masih punya {$jumlah} baris struktur mapel. Hapus struktur mapelnya dulu."
                );
            }

            DB::table('kurikulum_tahun_ajarans')->where('id', $impl->id)->delete();

            ActivityLog::log('delete', 'kurikulum_implementasi', (int) $impl->id, 'Implementasi kurikulum draft dihapus.');
        });
    }

    /**
     * Daftar kurikulum yang berlaku di tahun ajaran tertentu.
     * Dipakai saat operator buka form buat kelas.
     */
    public function kurikulumUntukTahunAjaran(int $schoolId, int $tahunAjaranId): \Illuminate\Support\Collection
    {
        return \DB::table('kurikulum_tahun_ajarans as kta')
            ->join('kurikulums as k', 'k.id', '=', 'kta.kurikulum_id')
            ->where('kta.school_id', $schoolId)
            ->where('kta.tahun_ajaran_id', $tahunAjaranId)
            ->where('kta.is_active', true)
            ->whereNull('k.deleted_at')
            ->select([
                'kta.ulid as implementasi_ulid',
                'k.ulid',
                'k.nama',
                'k.kode',
                'k.jenis',
                'kta.semester_id',
                'kta.tingkat_kelas',
                'kta.status',
                'kta.catatan',
            ])
            ->orderBy('k.tahun_berlaku', 'desc')
            ->get()
            ->map(function ($row) {
                $row->tingkat_kelas = $row->tingkat_kelas
                    ? json_decode($row->tingkat_kelas, true)
                    : null;
                return $row;
            });
    }
    
    /**
     * Jenis program yang boleh dipakai sekolah = jenjang ∩ kurikulum aktif.
     * Kurikulum aktif = yang terdaftar di tahun ajaran aktif sekolah (bisa >1).
     * Fallback ke kolom legacy schools.kurikulum jika belum ada yang terdaftar.
     */
    public function jenisProgramTersedia(\App\Models\School $school): array
    {
        $jenjang = $school->jenisProgramJenjang();
        if (empty($jenjang)) {
            return ['kurikulum' => [], 'jenis' => []];
        }
        // Hanya implementasi yang benar-benar AKTIF (sudah disetujui kepsek & diaktifkan)
        // pada tahun ajaran aktif. Draft/review/disetujui belum menentukan jenis program.
        $kurikulumIds = DB::table('kurikulum_tahun_ajarans as kta')
            ->join('tahun_ajarans as ta', 'ta.id', '=', 'kta.tahun_ajaran_id')
            ->where('kta.school_id', $school->id)
            ->where('ta.is_active', true)
            ->where('kta.status', 'active')
            ->pluck('kta.kurikulum_id')->unique()->values()->all();

        if (empty($kurikulumIds)) {
            // Sekolah yang SUDAH memakai alur implementasi (punya baris implementasi
            // di tahun ajaran mana pun) tapi belum ada yang aktif → jangan tampilkan apa pun.
            $sudahPakaiAlur = DB::table('kurikulum_tahun_ajarans')
                ->where('school_id', $school->id)
                ->exists();

            if ($sudahPakaiAlur) {
                return ['kurikulum' => [], 'jenis' => [], 'alasan' => 'BELUM_ADA_KURIKULUM_AKTIF'];
            }

            // Sekolah lama yang belum pernah memakai alur implementasi → kurikulum legacy.
            $legacy = $this->resolveIdDariLegacy($school->kurikulum);
            $kurikulumIds = $legacy ? [$legacy] : [];
        }

        $kurikulum = empty($kurikulumIds) ? collect() : DB::table('kurikulums')
            ->whereIn('id', $kurikulumIds)
            ->get(['id', 'kode', 'nama']);

        $aturan = DB::table('kurikulum_jenis_programs')
            ->whereIn('kurikulum_id', $kurikulumIds)
            ->where('is_active', true)
            ->get(['kurikulum_id', 'jenis_program']);

        $dariKurikulum = $aturan->pluck('jenis_program')->unique()->all();

        // Ada kurikulum yang tidak punya aturan (mis. kurikulum custom sekolah),
        // atau belum ada kurikulum sama sekali → tidak dibatasi.
        $adaTanpaAturan = empty($kurikulumIds)
            || count(array_diff($kurikulumIds, $aturan->pluck('kurikulum_id')->unique()->all())) > 0;

        $jenis = [];
        foreach (\App\Models\ProgramPendidikan::JENIS as $j) {
            if (!in_array($j, $jenjang, true))
                continue;
            if (!$adaTanpaAturan && !in_array($j, $dariKurikulum, true))
                continue;
            $jenis[] = ['value' => $j, 'label' => \App\Models\ProgramPendidikan::JENIS_LABEL[$j] ?? $j];
        }

        // Kurikulum yang hanya mengizinkan 'umum' (Cambridge/IB) → tampilkan Umum.
        if (empty($jenis) && in_array('umum', $dariKurikulum, true)) {
            $jenis[] = ['value' => 'umum', 'label' => \App\Models\ProgramPendidikan::JENIS_LABEL['umum']];
        }

        return ['kurikulum' => $kurikulum->values()->all(), 'jenis' => $jenis];
    }

    /** Aturan jenis program sebuah kurikulum, untuk layar pengaturan. */
    public function aturanProgram(Kurikulum $kurikulum, ?\App\Models\School $school = null): array
    {
        $dipilih = DB::table('kurikulum_jenis_programs')
            ->where('kurikulum_id', $kurikulum->id)
            ->where('is_active', true)
            ->pluck('jenis_program')->all();

        $jenjang = $school?->jenisProgramJenjang();

        return [
            'dibatasi' => !empty($dipilih),          // false = bebas (tanpa aturan)
            'bisa_diubah' => $kurikulum->school_id !== null,
            'jenis' => array_map(fn($j) => [
                'value' => $j,
                'label' => \App\Models\ProgramPendidikan::JENIS_LABEL[$j] ?? $j,
                'diizinkan' => in_array($j, $dipilih, true),
                // false = jenis ini tidak dipakai di jenjang sekolah (mis. Umum di SMA)
                'berlaku_di_sekolah' => $jenjang === null ? true : in_array($j, $jenjang, true),
            ], \App\Models\ProgramPendidikan::JENIS),
        ];
    }

    /** Ganti aturan. $jenis kosong = bebas (hapus semua aturan). */
    public function simpanAturanProgram(Kurikulum $kurikulum, array $jenis): void
    {
        DB::transaction(function () use ($kurikulum, $jenis) {
            DB::table('kurikulum_jenis_programs')->where('kurikulum_id', $kurikulum->id)->delete();

            $now = now();
            $rows = collect($jenis)->unique()->map(fn($j) => [
                'kurikulum_id' => $kurikulum->id,
                'jenis_program' => $j,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all();

            if ($rows) {
                DB::table('kurikulum_jenis_programs')->insert($rows);
            }
        });
    }
    
    /**
     * Program pendidikan yang kompatibel dengan kurikulum tertentu di sekolah ini.
     */
    public function programKompatibel(int $schoolId, int $kurikulumId): \Illuminate\Support\Collection
    {
        return DB::table('kurikulum_jenis_programs as kjp')
            ->join('program_pendidikans as pp', 'pp.jenis', '=', 'kjp.jenis_program')
            ->where('kjp.kurikulum_id', $kurikulumId)
            ->where('kjp.is_active', true)
            ->where('pp.school_id', $schoolId)
            ->whereNull('pp.deleted_at')
            ->select(['pp.id', 'pp.ulid', 'pp.nama', 'pp.jenis', 'pp.jenjang_sasaran', 'kjp.catatan'])
            ->orderBy('pp.jenis')
            ->get();
    }

    // ── Resolusi nilai legacy (kelas.kurikulum → kurikulums.id) ───────────────

    public function resolveIdDariLegacy(?string $legacy): ?int
    {
        $platform = fn() => DB::table('kurikulums')
            ->whereNull('school_id')
            ->whereNull('deleted_at');

        $kode = $legacy === 'K13' ? 'K13' : 'MERDEKA';

        $id = $platform()->where('kode', $kode)->value('id')
            ?? $platform()->where('is_platform_default', true)->value('id');

        return $id !== null ? (int) $id : null;
    }
    // ── Kurikulum Platform (school_id NULL) — hanya super admin ─────────────

    public function listPlatform(array $filters = []): LengthAwarePaginator
    {
        $page = Kurikulum::platformDefaults()
            ->when(
                isset($filters['is_active']),
                fn($q) => $q->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN))
            )
            ->when(
                $filters['search'] ?? null,
                fn($q, $s) => $q->where(
                    fn($sub) => $sub
                        ->where('nama', 'like', "%{$s}%")
                        ->orWhere('kode', 'like', "%{$s}%")
                )
            )
            ->when($filters['jenis'] ?? null, fn($q, $j) => $q->where('jenis', $j))
            ->orderBy('tahun_berlaku', 'desc')
            ->paginate($filters['per_page'] ?? 15);

        // Jumlah sekolah berbeda yang sudah mendaftarkan kurikulum ini ke tahun ajaran.
        $pakai = DB::table('kurikulum_tahun_ajarans')
            ->whereIn('kurikulum_id', $page->getCollection()->pluck('id'))
            ->selectRaw('kurikulum_id, COUNT(DISTINCT school_id) AS n')
            ->groupBy('kurikulum_id')
            ->pluck('n', 'kurikulum_id');

        $page->getCollection()->each(
            fn($k) => $k->dipakai_sekolah = (int) ($pakai[$k->id] ?? 0)
        );

        return $page;
    }

    public function createPlatform(array $data): Kurikulum
    {
        return DB::transaction(function () use ($data) {
            $this->kosongkanDefaultLain($data);

            return Kurikulum::create([...$data, 'school_id' => null]);
        });
    }

    public function updatePlatform(string $ulid, array $data): Kurikulum
    {
        $kurikulum = Kurikulum::platformDefaults()->where('ulid', $ulid)->firstOrFail();

        // Kode & jenis dikunci kalau sudah dipakai sekolah mana pun.
        if ($this->jumlahPemakaianPlatform($kurikulum) > 0) {
            foreach (['kode', 'jenis'] as $kolom) {
                if (array_key_exists($kolom, $data) && $data[$kolom] != $kurikulum->{$kolom}) {
                    throw new \DomainException(
                        "Kurikulum \"{$kurikulum->nama}\" sudah dipakai sekolah, {$kolom} tidak bisa diubah."
                    );
                }
            }
        }

        DB::transaction(function () use ($kurikulum, $data) {
            $this->kosongkanDefaultLain($data, $kurikulum->id, $kurikulum->jenis);
            $kurikulum->update($data);
        });

        return $kurikulum->fresh();
    }

    /** Nonaktif/aktif boleh walau sudah dipakai: sekolah yang sudah pakai tetap jalan. */
    public function setAktifPlatform(string $ulid, bool $aktif): void
    {
        Kurikulum::platformDefaults()->where('ulid', $ulid)->firstOrFail()
            ->update(['is_active' => $aktif]);
    }

    public function deletePlatform(string $ulid): void
    {
        $kurikulum = Kurikulum::platformDefaults()->where('ulid', $ulid)->firstOrFail();

        $dipakai = $this->jumlahPemakaianPlatform($kurikulum);
        if ($dipakai > 0) {
            throw new \DomainException(
                "Kurikulum \"{$kurikulum->nama}\" tidak bisa dihapus karena dipakai {$dipakai} data " .
                "(kelas, mata pelajaran, atau tahun ajaran sekolah). Nonaktifkan saja."
            );
        }

        DB::transaction(function () use ($kurikulum) {
            $kurikulum->komponenNilais()->withoutGlobalScopes()->delete();
            $kurikulum->delete();
        });
    }

    /** Total pemakaian lintas SEMUA sekolah (scope tenant dimatikan). */
    private function jumlahPemakaianPlatform(Kurikulum $kurikulum): int
    {
        return $kurikulum->kelas()->withoutGlobalScopes()->count()
            + $kurikulum->mapels()->withoutGlobalScopes()->count()
            + DB::table('kurikulum_tahun_ajarans')->where('kurikulum_id', $kurikulum->id)->count();
    }

    /** Hanya satu is_platform_default per jenis. */
    private function kosongkanDefaultLain(array $data, ?int $kecualiId = null, ?string $jenisSekarang = null): void
    {
        if (empty($data['is_platform_default'])) {
            return;
        }

        Kurikulum::platformDefaults()
            ->where('jenis', $data['jenis'] ?? $jenisSekarang)
            ->when($kecualiId, fn($q) => $q->where('id', '!=', $kecualiId))
            ->update(['is_platform_default' => false]);
    }


    // ── Helpers Private ──────────────────────────────────────────────────────

    private function syncKomponenNilais(Kurikulum $kurikulum, int $schoolId, array $komponens): void
    {
        $kurikulum->komponenNilais()->where('school_id', $schoolId)->delete();

        $now = now();
        $userId = auth()->id();

        $insert = collect($komponens)->map(fn($k, $idx) => [
            'school_id' => $schoolId,
            'kurikulum_id' => $kurikulum->id,
            'nama' => $k['nama'],
            'kode' => $k['kode'] ?? null,
            'kategori' => $k['kategori'],
            'bobot_persen' => $k['bobot_persen'] ?? null,
            'urutan' => $k['urutan'] ?? ($idx + 1),
            'is_wajib' => $k['is_wajib'] ?? true,
            'is_active' => true,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ])->toArray();

        KurikulumKomponenNilai::insert($insert);
    }

    public function getStats(int $schoolId): array
    {
        $base = Kurikulum::availableForSchool($schoolId);

        return [
            'total' => (clone $base)->count(),
            'platform' => (clone $base)->whereNull('school_id')->count(),
            'custom' => (clone $base)->where('school_id', $schoolId)->count(),
            'aktif' => (clone $base)->where('is_active', true)->count(),
            'nonaktif' => (clone $base)->where('is_active', false)->count(),
        ];
    }
}