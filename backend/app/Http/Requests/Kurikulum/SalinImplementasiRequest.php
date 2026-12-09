<?php

namespace App\Http\Requests\Kurikulum;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalinImplementasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('master_data.kurikulum.manage');
    }

    public function rules(): array
    {
        return [
            'tahun_ajaran_asal_ulid' => [
                'required',
                'string',
                'size:26',
                Rule::exists('tahun_ajarans', 'ulid')->whereNull('deleted_at')
            ],
            'tahun_ajaran_tujuan_ulid' => [
                'required',
                'string',
                'size:26',
                'different:tahun_ajaran_asal_ulid',
                Rule::exists('tahun_ajarans', 'ulid')->whereNull('deleted_at')
            ],
            'implementasi_ulids' => ['nullable', 'array'],
            'implementasi_ulids.*' => ['string', 'size:26'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'tahun_ajaran_tujuan_ulid.different' => 'Tahun ajaran asal dan tujuan tidak boleh sama.',
        ];
    }
}