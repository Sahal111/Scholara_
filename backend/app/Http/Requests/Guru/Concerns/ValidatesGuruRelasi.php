<?php

namespace App\Http\Requests\Guru\Concerns;

/**
 * Aturan validasi bagian relasi guru (keluarga, anak, kontak darurat,
 * administrasi) yang dikirim bersama data utama dan disimpan dalam
 * SATU transaksi di GuruProfileController.
 */
trait ValidatesGuruRelasi
{
    protected function relasiRules(): array
    {
        return [
            'keluarga' => ['nullable', 'array'],
            'keluarga.status_perkawinan' => ['nullable', 'in:Belum Menikah,Menikah,Cerai Hidup,Cerai Mati'],
            'keluarga.nama_pasangan' => ['nullable', 'string', 'max:150'],
            'keluarga.nik_pasangan' => ['nullable', 'string', 'max:16'],
            'keluarga.pekerjaan_pasangan' => ['nullable', 'string', 'max:100'],
            'keluarga.jumlah_anak' => ['nullable', 'integer', 'min:0'],

            'anaks' => ['nullable', 'array'],
            'anaks.*.nama' => ['required', 'string', 'max:150'],
            'anaks.*.jenis_kelamin' => ['nullable', 'in:L,P'],
            'anaks.*.tanggal_lahir' => ['nullable', 'date'],
            'anaks.*.urutan' => ['nullable', 'integer', 'min:1'],
            'anaks.*.keterangan' => ['nullable', 'string', 'max:255'],

            'kontak_darurat' => ['nullable', 'array'],
            'kontak_darurat.*.id' => ['nullable', 'integer'],
            'kontak_darurat.*.nama' => ['required', 'string', 'max:150'],
            'kontak_darurat.*.hubungan' => ['required', 'string', 'max:50'],
            'kontak_darurat.*.no_hp' => ['required', 'string', 'max:20'],
            'kontak_darurat.*.alamat' => ['nullable', 'string', 'max:255'],
            'kontak_darurat.*.is_primary' => ['nullable', 'boolean'],

            'administrasi' => ['nullable', 'array'],
            'administrasi.nama_bank' => ['nullable', 'string', 'max:60'],
            'administrasi.no_rekening' => ['nullable', 'string', 'max:30'],
            'administrasi.atas_nama' => ['nullable', 'string', 'max:150'],
            'administrasi.cabang' => ['nullable', 'string', 'max:100'],
            'administrasi.npwp' => ['nullable', 'string', 'max:20'],
            'administrasi.no_bpjs_kesehatan' => ['nullable', 'string', 'max:30'],
            'administrasi.no_bpjs_ketenagakerjaan' => ['nullable', 'string', 'max:30'],
            'administrasi.gaji_pokok' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'administrasi.tunjangan_fungsional' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'administrasi.tunjangan_profesi' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }

    public function attributes(): array
    {
        return [
            'anaks.*.nama' => 'nama anak',
            'anaks.*.jenis_kelamin' => 'jenis kelamin anak',
            'anaks.*.tanggal_lahir' => 'tanggal lahir anak',
            'kontak_darurat.*.nama' => 'nama kontak darurat',
            'kontak_darurat.*.hubungan' => 'hubungan kontak darurat',
            'kontak_darurat.*.no_hp' => 'nomor HP kontak darurat',
            'keluarga.status_perkawinan' => 'status pernikahan',
        ];
    }
}