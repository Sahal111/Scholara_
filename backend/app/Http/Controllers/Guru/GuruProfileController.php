<?php

namespace App\Http\Controllers\Guru;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guru\StoreGuruRequest;
use App\Http\Requests\Guru\UpdateGuruRequest;
use App\Http\Resources\GuruResource;
use App\Models\Guru;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\Guru\KoreksiNuptkRequest;

class GuruProfileController extends Controller
{
    /**
     * Display a listing of teachers with filtering & pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Guru::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('nuptk', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status_keaktifan')) {
            $query->where('status_keaktifan', $request->status_keaktifan);
        }

        if ($request->filled('status_aktif')) {
            $query->where('status_aktif', filter_var($request->status_aktif, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('jenis_ptk')) {
            $query->where('jenis_ptk', $request->jenis_ptk);
        }

        $perPage = (int) $request->get('per_page', 15);
        $gurus = $query->latest()->paginate($perPage);

        return $this->success(GuruResource::collection($gurus));
    }

    /**
     * Store a newly created teacher profile.
     */
    public function store(StoreGuruRequest $request): JsonResponse
    {
        $data = $request->validated();
        [$data, $relasi] = $this->pisahRelasi($data);

        // Guru + keluarga + anak + kontak darurat + rekening: satu transaksi.
        // Kalau satu bagian gagal, semuanya dibatalkan (tidak ada guru yatim).
        $guru = DB::transaction(function () use ($data, $relasi) {
            $guru = Guru::create($data);
            $this->simpanRelasi($guru, $relasi);
            return $guru;
        });

        if ($request->hasFile('foto')) {
            $guru->update(['foto' => $request->file('foto')->store('foto-guru', 'public')]);
        }

        return $this->created(new GuruResource($guru), 'Data guru berhasil ditambahkan.');
    }

    /**
     * Display the specified teacher profile.
     */
    public function show(string $guruUlid): JsonResponse
    {
        $guru = Guru::with([
            'user',
            'dokumens',
            'pendidikans',
            'keluarga',
            'anaks',
            'kontakDarurat',
            'rekenings',
            'jabatanAktif',
        ])
            ->where('ulid', $guruUlid)
            ->first();

        if (!$guru) {
            return $this->notFound('Data guru tidak ditemukan.');
        }

        return $this->success(new GuruResource($guru));
    }

    /**
     * Update the specified teacher profile.
     */
    public function update(UpdateGuruRequest $request, string $guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->first();

        if (!$guru) {
            return $this->notFound('Data guru tidak ditemukan.');
        }

        $data = $request->validated();
        [$data, $relasi] = $this->pisahRelasi($data);

        DB::transaction(function () use ($guru, $data, $relasi) {
            $guru->update($data);
            $this->simpanRelasi($guru, $relasi);
        });

        if ($request->hasFile('foto')) {
            $guru->update(['foto' => $request->file('foto')->store('foto-guru', 'public')]);
        }

        return $this->success(new GuruResource($guru), 'Data guru berhasil diperbarui.');
    }

    private const BAGIAN_RELASI = ['keluarga', 'anaks', 'kontak_darurat', 'administrasi'];

    /** Pisahkan kolom guru dari bagian relasi pada data tervalidasi. */
    private function pisahRelasi(array $validated): array
    {
        return [
            Arr::except($validated, self::BAGIAN_RELASI),
            Arr::only($validated, self::BAGIAN_RELASI),
        ];
    }

    /**
     * Simpan bagian relasi. Bagian yang TIDAK dikirim dibiarkan apa adanya.
     * Dipanggil di dalam DB::transaction oleh store() dan update().
     */
    private function simpanRelasi(Guru $guru, array $relasi): void
    {
        if (array_key_exists('keluarga', $relasi)) {
            $k = $relasi['keluarga'] ?? [];
            $guru->keluarga()->updateOrCreate(
                ['guru_id' => $guru->id],
                [
                    'status_perkawinan' => $k['status_perkawinan'] ?? null,
                    'nama_pasangan' => $k['nama_pasangan'] ?? null,
                    'nik_pasangan' => $k['nik_pasangan'] ?? null,
                    'pekerjaan_pasangan' => $k['pekerjaan_pasangan'] ?? null,
                    'jumlah_anak' => $k['jumlah_anak'] ?? 0,
                ]
            );
        }

        if (array_key_exists('anaks', $relasi)) {
            $guru->anaks()->delete();
            foreach (array_values($relasi['anaks'] ?? []) as $i => $a) {
                $guru->anaks()->create([
                    'nama' => $a['nama'],
                    'jenis_kelamin' => $a['jenis_kelamin'] ?? null,
                    'tanggal_lahir' => $a['tanggal_lahir'] ?? null,
                    'urutan' => $a['urutan'] ?? ($i + 1),
                    'keterangan' => $a['keterangan'] ?? null,
                ]);
            }
        }

        // Kontak darurat = set penuh: yang punya id diperbarui, tanpa id dibuat,
        // yang tidak ada lagi di daftar dihapus.
        if (array_key_exists('kontak_darurat', $relasi)) {
            $simpanId = [];
            foreach ($relasi['kontak_darurat'] ?? [] as $k) {
                $attrs = [
                    'nama' => $k['nama'],
                    'hubungan' => $k['hubungan'],
                    'no_hp' => $k['no_hp'],
                    'alamat' => $k['alamat'] ?? null,
                    'is_primary' => (bool) ($k['is_primary'] ?? false),
                ];

                $row = !empty($k['id']) ? $guru->kontakDarurat()->find($k['id']) : null;
                if ($row) {
                    $row->update($attrs);
                } else {
                    $row = $guru->kontakDarurat()->create($attrs);
                }
                $simpanId[] = $row->id;
            }
            $guru->kontakDarurat()->whereNotIn('id', $simpanId)->delete();
        }

        if (!empty($relasi['administrasi'])) {
            $ada = array_filter($relasi['administrasi'], fn($v) => $v !== null && $v !== '');
            if ($ada) {
                $guru->rekenings()->updateOrCreate(
                    ['guru_id' => $guru->id, 'is_primary' => 1],
                    Arr::only($relasi['administrasi'], [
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
            }
        }
    }

    /**
     * Remove the specified teacher profile (soft delete).
     */
    public function destroy(string $guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();

        $guru->delete();

        return $this->success(null, 'Data guru berhasil dihapus');
    }

    /**
     * Force delete (permanent).
     */
    public function forceDelete(string $guruUlid): JsonResponse
    {
        $guru = Guru::withTrashed()->where('ulid', $guruUlid)->first();

        if (!$guru) {
            return $this->notFound('Data guru tidak ditemukan.');
        }

        if ($guru->foto && Storage::disk('public')->exists($guru->foto)) {
            Storage::disk('public')->delete($guru->foto);
        }

        $guru->forceDelete();

        return $this->success(null, 'Data guru berhasil dihapus permanen.');
    }

    /**
     * Statistik ringkasan guru untuk dashboard.
     */
    public function stats(Request $request): JsonResponse
    {
        $total = Guru::count();
        $aktif = Guru::where('status_aktif', true)->count();
        $nonAktif = Guru::where('status_aktif', false)->count();
        $terverifikasi = Guru::whereNotNull('verified_at')->count();

        $perJenisPtk = Guru::selectRaw('jenis_ptk, count(*) as total')
            ->groupBy('jenis_ptk')
            ->pluck('total', 'jenis_ptk');

        return $this->success([
            'total' => $total,
            'aktif' => $aktif,
            'non_aktif' => $nonAktif,
            'terverifikasi' => $terverifikasi,
            'per_jenis_ptk' => $perJenisPtk,
        ]);
    }

    /**
     * Dropdown list (id + nama) untuk select/autocomplete.
     */
    public function dropdown(Request $request): JsonResponse
    {
        $gurus = Guru::where('status_aktif', true)
            ->when($request->filled('search'), fn($q) => $q->where('nama', 'like', '%' . $request->search . '%'))
            ->select('id', 'ulid', 'nuptk', 'nama', 'jenis_ptk')
            ->orderBy('nama')
            ->limit(50)
            ->get();

        return $this->success($gurus);
    }

    /**
     * Guru yang perlu perhatian (non-aktif / belum verifikasi).
     */
    public function perhatianDetail(Request $request): JsonResponse
    {
        $gurus = Guru::where(function ($q) {
            $q->where('status_aktif', false)
                ->orWhereNull('verified_at');
        })
            ->select('id', 'ulid', 'nuptk', 'nama', 'jenis_ptk', 'status_aktif', 'verified_at')
            ->latest()
            ->paginate((int) $request->get('per_page', 15));

        return $this->success($gurus);
    }

    /**
     * Guru yang belum ada penugasan mengajar.
     */
    public function tanpaPenugasan(Request $request): JsonResponse
    {
        $gurus = Guru::where('status_aktif', true)
            ->doesntHave('jadwals')
            ->select('id', 'ulid', 'nuptk', 'nama', 'jenis_ptk')
            ->orderBy('nama')
            ->paginate((int) $request->get('per_page', 15));

        return $this->success($gurus);
    }

    /**
     * Aktivitas terkini (guru yang baru dibuat/diupdate).
     */
    public function aktivitasTerkini(Request $request): JsonResponse
    {
        $gurus = Guru::with('user:id,username,last_login_at')
            ->select('id', 'ulid', 'nuptk', 'nama', 'jenis_ptk', 'status_aktif', 'updated_at')
            ->latest('updated_at')
            ->limit(10)
            ->get();

        return $this->success($gurus);
    }

    /**
     * Daftar guru yang sudah di-soft delete (trash).
     */
    public function trash(Request $request): JsonResponse
    {
        $gurus = Guru::onlyTrashed()
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where('nama', 'like', '%' . $request->search . '%')
                    ->orWhere('nuptk', 'like', '%' . $request->search . '%');
            })
            ->paginate((int) $request->get('per_page', 15));

        return $this->success($gurus);
    }

    /**
     * Upload/ganti foto guru.
     */
    public function uploadFoto(Request $request, string $guruUlid): JsonResponse
    {
        $request->validate(
            ['foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']],
            [
                'foto.max' => 'Ukuran foto maksimal 5 MB.',
                'foto.image' => 'File harus berupa gambar (JPG, PNG, WEBP).',
                'foto.mimes' => 'Format foto harus JPG, PNG, atau WEBP.',
                'foto.uploaded' => 'Foto gagal diunggah. Ukuran file melebihi batas server.',
            ],
        );
        
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();

        if ($guru->foto && Storage::disk('public')->exists($guru->foto)) {
            Storage::disk('public')->delete($guru->foto);
        }

        $path = $request->file('foto')->store('foto-guru', 'public');
        $guru->update(['foto' => $path]);

        return $this->success(['foto' => $path], 'Foto berhasil diupload.');
    }

    /**
     * Koreksi NUPTK guru.
     */
    public function koreksiNuptk(KoreksiNuptkRequest $request, string $guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();
        $lama = $guru->nuptk;
        $guru->update(['nuptk' => $request->validated()['nuptk_baru']]);

        \Log::info('Koreksi NUPTK', [
            'guru_ulid' => $guru->ulid,
            'nuptk_lama' => $lama,
            'nuptk_baru' => $guru->nuptk,
            'alasan' => $request->validated()['alasan'],
            'oleh_user_id' => $request->user()?->id,
        ]);
        
        return $this->success(new GuruResource($guru), 'NUPTK berhasil dikoreksi.');
    }

    /**
     * Restore guru dari trash.
     */
    public function restore(string $guruUlid): JsonResponse
    {
        $guru = Guru::onlyTrashed()->where('ulid', $guruUlid)->firstOrFail();
        $guru->restore();
        return $this->success(null, 'Data guru berhasil dipulihkan');
    }

    /**
     * Verifikasi data guru.
     */
    public function verifikasi(string $guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();
        $guru->update(['verified_at' => now()]);

        return $this->success(new GuruResource($guru), 'Data guru berhasil diverifikasi.');
    }

    /**
     * Batalkan verifikasi guru.
     */
    public function batalVerifikasi(string $guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();
        $guru->update(['verified_at' => null]);

        return $this->success(new GuruResource($guru), 'Verifikasi guru berhasil dibatalkan.');
    }
}