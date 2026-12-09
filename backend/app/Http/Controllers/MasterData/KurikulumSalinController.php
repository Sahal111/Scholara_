<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kurikulum\SalinImplementasiRequest;
use App\Services\KurikulumSalinService;
use Illuminate\Http\JsonResponse;

class KurikulumSalinController extends Controller
{
    public function __construct(private readonly KurikulumSalinService $service)
    {
    }

    /** POST /kurikulum/tahun-ajaran/salin-implementasi */
    public function salin(SalinImplementasiRequest $request): JsonResponse
    {
        $schoolId = app()->bound('current_school_id') ? app('current_school_id') : null;
        if ($schoolId === null) {
            return $this->error('Sekolah tidak teridentifikasi.', 'SCHOOL_NOT_FOUND', 400);
        }

        $v = $request->validated();

        $hasil = $this->service->salinDariTahunAjaran(
            $schoolId,
            $v['tahun_ajaran_asal_ulid'],
            $v['tahun_ajaran_tujuan_ulid'],
            $v['implementasi_ulids'] ?? null,
            (bool) ($v['dry_run'] ?? false),
        );

        $pesan = $hasil['dry_run']
            ? ''
            : count($hasil['disalin']) . ' kurikulum disalin sebagai Draft.';

        return $this->success($hasil, $pesan);
    }
}