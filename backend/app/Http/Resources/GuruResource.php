<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GuruResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ulid' => $this->ulid,
            'school_id' => $this->school_id,
            'nama' => $this->nama,
            'nama_lengkap' => $this->nama_lengkap,
            'gelar_depan' => $this->gelar_depan,
            'gelar_belakang' => $this->gelar_belakang,
            'nik' => $this->nik,
            'nuptk' => $this->nuptk,
            'nip' => $this->nip,
            'jenis_kelamin' => $this->jenis_kelamin,
            'tempat_lahir' => $this->tempat_lahir,
            'tanggal_lahir' => $this->tanggal_lahir?->format('Y-m-d'),
            'agama' => $this->agama,
            'no_hp' => $this->no_hp,
            'no_wa' => $this->no_wa,
            'email' => $this->email,
            'status_kepegawaian' => $this->status_kepegawaian,
            'status_aktif' => (bool) $this->status_aktif,
            'jenis_ptk' => $this->jenis_ptk,
            'foto_url' => $this->foto ? asset('storage/' . $this->foto) : null,
            'is_verified' => (bool) $this->is_verified,
            'national_ids' => $this->national_ids ?? [],
            'address_details' => $this->address_details ?? [],

            // Identitas tambahan
            'nip_lama' => $this->nip_lama,
            'no_karpeg' => $this->no_karpeg,
            'no_karis_karsu' => $this->no_karis_karsu,
            'no_kk' => $this->no_kk,
            'golongan_darah' => $this->golongan_darah,
            'kewarganegaraan' => $this->kewarganegaraan,
            'status_hidup' => $this->status_hidup,
            'nama_ibu_kandung' => $this->nama_ibu_kandung,

            // Alamat (kolom flat, dibaca form Edit)
            'alamat_jalan' => $this->alamat_jalan,
            'rt' => $this->rt,
            'rw' => $this->rw,
            'dusun' => $this->dusun,
            'desa_kelurahan' => $this->desa_kelurahan,
            'kecamatan' => $this->kecamatan,
            'kota_kabupaten' => $this->kota_kabupaten,
            'provinsi' => $this->provinsi,
            'kode_pos' => $this->kode_pos,

            // Kepegawaian tambahan
            'status_keaktifan' => $this->status_keaktifan,
            'tanggal_bergabung' => $this->tanggal_bergabung?->format('Y-m-d'),
            'tmt_pns' => $this->tmt_pns?->format('Y-m-d'),
            'tmt_gty' => $this->tmt_gty?->format('Y-m-d'),
            'no_sk_pengangkatan' => $this->no_sk_pengangkatan,
            'tgl_sk_pengangkatan' => $this->tgl_sk_pengangkatan?->format('Y-m-d'),
            'instansi_pengangkat' => $this->instansi_pengangkat,
            'masa_kerja_tahun' => $this->masa_kerja_tahun,
            'foto' => $this->foto,

            // Relasi (hanya muncul jika di-load, jadi daftar guru tetap ringan)
            'keluarga' => $this->whenLoaded('keluarga'),
            'anaks' => $this->whenLoaded('anaks'),
            'kontak_darurat' => $this->whenLoaded('kontakDarurat'),
            'rekenings' => $this->whenLoaded('rekenings'),
            'jabatan_aktif' => $this->whenLoaded('jabatanAktif'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'user' => new UserResource($this->whenLoaded('user')),
            'dokumens' => GuruDokumenResource::collection($this->whenLoaded('dokumens')),
        ];
    }
}