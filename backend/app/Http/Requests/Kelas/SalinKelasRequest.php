<?php

namespace App\Http\Requests\Kelas;

use Illuminate\Foundation\Http\FormRequest;

class SalinKelasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // izin dijaga middleware route: permission:master_data.kelas.manage
    }

    public function rules(): array
    {
        return [
            'tahun_ajaran_asal_ulid' => ['required', 'string', 'size:26'],
            'tahun_ajaran_tujuan_ulid' => ['required', 'string', 'size:26', 'different:tahun_ajaran_asal_ulid'],
            'mode_tingkat' => ['nullable', 'in:naik,tetap'],
            'items' => ['nullable', 'array', 'min:1', 'max:200'],
            'items.*.kelas_id' => ['required', 'integer'],
            'items.*.tingkat' => ['nullable', 'integer', 'between:1,13'],
            'items.*.nama_kelas' => ['nullable', 'string', 'max:100'],
            'dry_run' => ['nullable', 'boolean'],
        ];
    }
}