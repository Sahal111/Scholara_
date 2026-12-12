<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ruang\RuangRequest;
use App\Http\Resources\RuangResource;
use App\Models\Kelas;
use App\Models\Ruang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RuangController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = Ruang::query()
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = '%' . $request->search . '%';
                $q->where(fn($w) => $w->where('nama', 'like', $s)
                    ->orWhere('kode', 'like', $s)
                    ->orWhere('gedung', 'like', $s));
            })
            ->when($request->filled('jenis'), fn($q) => $q->where('jenis', $request->jenis))
            ->when(
                $request->filled('is_active'),
                fn($q) => $q->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN))
            )
            ->withCount('kelas')
            ->orderBy('nama')
            ->paginate((int) ($request->per_page ?? 15));

        return $this->success(RuangResource::collection($data));
    }

    /** Ruang aktif untuk dropdown (form kelas, dll). */
    public function dropdown(): JsonResponse
    {
        $data = Ruang::where('is_active', true)
            ->orderBy('nama')
            ->get(['id', 'ulid', 'kode', 'nama', 'jenis', 'kapasitas']);

        return $this->success($data);
    }

    public function jenis(): JsonResponse
    {
        return $this->success(
            collect(Ruang::JENIS)->map(fn($label, $value) => ['value' => $value, 'label' => $label])->values()
        );
    }

    public function show(string $ulid): JsonResponse
    {
        $ruang = Ruang::withCount('kelas')->where('ulid', $ulid)->firstOrFail();

        return $this->success(new RuangResource($ruang));
    }

    public function store(RuangRequest $request): JsonResponse
    {
        $ruang = Ruang::create($request->validated() + ['is_active' => true]);

        return $this->created(new RuangResource($ruang), 'Ruang berhasil ditambahkan.');
    }

    public function update(RuangRequest $request, string $ulid): JsonResponse
    {
        $ruang = Ruang::where('ulid', $ulid)->firstOrFail();
        $ruang->update($request->validated());

        // Nama ruang berubah → samakan kolom lama kelas.ruangan (cadangan tampilan).
        if ($ruang->wasChanged('nama')) {
            Kelas::where('ruang_id', $ruang->id)->update(['ruangan' => mb_substr($ruang->nama, 0, 50)]);
        }

        return $this->success(new RuangResource($ruang->fresh()), 'Ruang berhasil diperbarui.');
    }

    public function destroy(string $ulid): JsonResponse
    {
        $ruang = Ruang::where('ulid', $ulid)->firstOrFail();

        $dipakai = Kelas::where('ruang_id', $ruang->id)->count();
        if ($dipakai > 0) {
            return $this->error(
                "Ruang masih dipakai {$dipakai} kelas. Pindahkan kelasnya ke ruang lain atau nonaktifkan ruang ini.",
                'RUANG_DIPAKAI',
                422
            );
        }

        $ruang->delete();

        return $this->success(null, 'Ruang berhasil dihapus.');
    }
}