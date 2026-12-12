<?php

namespace App\Http\Requests\Ruang;

use App\Models\Ruang;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // izin dijaga middleware route: permission:master_data.ruang.manage
    }

    public function rules(): array
    {
        $schoolId = app()->bound('current_school_id') ? app('current_school_id') : $this->user()?->school_id;
        $ulid = $this->route('ulid');

        return [
            'nama' => [
                'required',
                'string',
                'max:100',
                Rule::unique('ruangs', 'nama')
                    ->where('school_id', $schoolId)
                    ->whereNull('deleted_at')
                    ->ignore($ulid, 'ulid'),
            ],
            'kode' => ['nullable', 'string', 'max:20'],
            'jenis' => ['required', Rule::in(array_keys(Ruang::JENIS))],
            'kapasitas' => ['nullable', 'integer', 'between:1,1000'],
            'gedung' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.unique' => 'Nama ruang sudah dipakai di sekolah ini.',
            'jenis.in' => 'Jenis ruang tidak dikenal.',
        ];
    }
}