<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kelas\SalinKelasRequest;
use App\Services\KelasSalinService;
use Illuminate\Http\JsonResponse;

class KelasSalinController extends Controller
{
    public function salin(SalinKelasRequest $request, KelasSalinService $service): JsonResponse
    {
        $schoolId = (int) (app()->bound('current_school_id')
            ? app('current_school_id')
            : $request->user()->school_id);

        $hasil = $service->salin(
            $schoolId,
            $request->input('tahun_ajaran_asal_ulid'),
            $request->input('tahun_ajaran_tujuan_ulid'),
            $request->input('items'),
            $request->input('mode_tingkat', 'naik'),
            $request->boolean('dry_run')
        );

        $pesan = '';
        if (!$hasil['dry_run']) {
            $pesan = count($hasil['disalin']) . ' kelas disalin.';
            if (count($hasil['dilewati']) > 0) {
                $pesan .= ' ' . count($hasil['dilewati']) . ' dilewati.';
            }
        }

        return $this->success($hasil, $pesan);
    }
}