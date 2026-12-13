<?php

namespace App\Http\Controllers\MasterData\Guru;

use App\Http\Controllers\Controller;
use App\Http\Requests\Guru\StoreKompetensiRequest;
use App\Models\Guru;
use Illuminate\Http\JsonResponse;

class GuruKompetensiController extends Controller
{
    public function index($guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();

        return $this->success($guru->kompetensi);
    }

    public function store(StoreKompetensiRequest $request, $guruUlid): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();

        $data = $guru->kompetensi()->create(
            $request->only(['jenis', 'nama', 'tingkat', 'keterangan'])
        );

        return $this->created($data, 'Kompetensi ditambahkan.');
    }

    public function update(StoreKompetensiRequest $request, $guruUlid, $id): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();
        $komp = $guru->kompetensi()->findOrFail($id);

        $komp->update($request->only(['jenis', 'nama', 'tingkat', 'keterangan']));

        return $this->success($komp, 'Kompetensi diperbarui.');
    }

    public function destroy($guruUlid, $id): JsonResponse
    {
        $guru = Guru::where('ulid', $guruUlid)->firstOrFail();
        $guru->kompetensi()->findOrFail($id)->delete();

        return $this->success(message: 'Kompetensi dihapus.');
    }
}