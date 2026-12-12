<?php

namespace App\Http\Resources;

use App\Models\Ruang;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ruang */
class RuangResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'ulid' => $this->ulid,
            'kode' => $this->kode,
            'nama' => $this->nama,
            'jenis' => $this->jenis,
            'jenis_label' => Ruang::JENIS[$this->jenis] ?? $this->jenis,
            'kapasitas' => $this->kapasitas,
            'gedung' => $this->gedung,
            'keterangan' => $this->keterangan,
            'is_active' => (bool) $this->is_active,
            'jumlah_kelas' => $this->whenCounted('kelas'),
        ];
    }
}