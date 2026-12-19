<?php

namespace App\Http\Requests\Guru;

use Illuminate\Foundation\Http\FormRequest;

class UpdateKepegawaianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status_kepegawaian' => ['nullable', 'string', 'max:50'],
            'jenis_ptk' => ['nullable', 'string', 'max:50'],
            'status_aktif' => ['nullable', 'boolean'],
            'no_sk_pengangkatan' => ['nullable', 'string', 'max:100'],
            'tgl_sk_pengangkatan' => ['nullable', 'date'],
            'instansi_pengangkat' => ['nullable', 'string', 'max:150'],
            'tmt_pns' => ['nullable', 'date'],
            'tmt_gty' => ['nullable', 'date'],
            'masa_kerja_tahun' => ['nullable', 'integer', 'min:0', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'masa_kerja_tahun.integer' => 'Masa kerja harus berupa angka bulat.',
            'masa_kerja_tahun.min' => 'Masa kerja tidak boleh negatif.',
            'masa_kerja_tahun.max' => 'Masa kerja maksimal 50 tahun.',
            'instansi_pengangkat.max' => 'Instansi pengangkat maksimal 150 karakter.',
        ];
    }
}