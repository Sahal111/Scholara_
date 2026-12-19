<?php

namespace App\Http\Requests\Guru;

use App\Models\Guru;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGuruRequest extends FormRequest
{
    use \App\Http\Requests\Guru\Concerns\ValidatesGuruRelasi;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $guruUlid = $this->route('guruUlid');
        $guruId = $guruUlid
            ? \App\Models\Guru::withTrashed()->where('ulid', $guruUlid)->value('id')
            : ($this->route('id') ?? $this->input('id'));
        $schoolId = (app()->bound('current_school_id') ? app('current_school_id') : null) ?? $this->input('school_id');

        return [
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'nik' => [
                'nullable',
                'string',
                'size:16',
                Rule::unique('gurus', 'nik')->where(fn ($q) => $q->where('school_id', $schoolId))->ignore($guruId),
            ],
            'nuptk' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('gurus', 'nuptk')->where(fn ($q) => $q->where('school_id', $schoolId))->ignore($guruId),
            ],
            'nip' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('gurus', 'nip')->where(fn ($q) => $q->where('school_id', $schoolId))->ignore($guruId),
            ],
            'email' => [
                'nullable',
                'email',
                'max:150',
                Rule::unique('gurus', 'email')->where(fn ($q) => $q->where('school_id', $schoolId))->ignore($guruId),
            ],
            'no_hp' => ['nullable', 'string', 'max:20'],
            'jenis_kelamin' => ['sometimes', 'required', 'in:L,P'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'after:1940-01-01', 'before:today'],
            'agama' => ['nullable', 'string', 'max:50'],
            'status_kepegawaian' => ['nullable', 'string', 'in:PNS,PPPK,GTY,GTT,Honorer,Lainnya'],

            'jenis_ptk' => ['nullable', 'string', 'max:50'],
            'alamat_jalan' => ['nullable', 'string'],
            'rt' => ['nullable', 'string', 'max:4'],
            'rw' => ['nullable', 'string', 'max:4'],
            'dusun' => ['nullable', 'string', 'max:100'],
            'desa_kelurahan' => ['nullable', 'string', 'max:100'],
            'kecamatan' => ['nullable', 'string', 'max:100'],
            'kota_kabupaten' => ['nullable', 'string', 'max:100'],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'kode_pos' => ['nullable', 'string', 'max:10'],

            'nip_lama' => ['nullable', 'string', 'max:30'],
            'no_karpeg' => ['nullable', 'string', 'max:30'],
            'no_karis_karsu' => ['nullable', 'string', 'max:30'],
            'no_kk' => ['nullable', 'string', 'max:16'],
            'golongan_darah' => ['nullable', 'in:A,B,AB,O,-'],
            'kewarganegaraan' => ['nullable', 'string', 'max:50'],
            'status_hidup' => ['nullable', 'string', 'max:30'],
            'nama_ibu_kandung' => ['nullable', 'string', 'max:150'],
            'no_wa' => ['nullable', 'string', 'max:20'],
            'gelar_depan' => ['nullable', 'string', 'max:30'],
            'gelar_belakang' => ['nullable', 'string', 'max:30'],

            'status_keaktifan' => ['nullable', 'string', 'in:Aktif,Cuti,Pensiun,Mutasi,Keluar'],
            'tanggal_bergabung' => ['nullable', 'date'],
            'tmt_pns' => ['nullable', 'date'],
            'tmt_gty' => ['nullable', 'date'],
            'no_sk_pengangkatan' => ['nullable', 'string', 'max:100'],
            'tgl_sk_pengangkatan' => ['nullable', 'date'],
            'instansi_pengangkat' => ['nullable', 'string', 'max:150'],
            'masa_kerja_tahun' => ['nullable', 'integer', 'min:0', 'max:50'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ] + $this->relasiRules();
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama guru wajib diisi.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
            'jenis_kelamin.in' => 'Jenis kelamin harus L atau P.',
            'nik.unique' => 'NIK ini sudah terdaftar di sekolah ini.',
            'nuptk.unique' => 'NUPTK ini sudah terdaftar di sekolah ini.',
            'nip.unique' => 'NIP ini sudah terdaftar di sekolah ini.',
            'email.unique' => 'Email ini sudah terdaftar di sekolah ini.',
            'nuptk.required' => 'NUPTK wajib diisi.',
            'masa_kerja_tahun.max' => 'Masa kerja maksimal 50 tahun.',
            'masa_kerja_tahun.integer' => 'Masa kerja harus berupa angka bulat.',
            'tanggal_lahir.after' => 'Tanggal lahir tidak valid (minimal tahun 1940).',
            'tanggal_lahir.before' => 'Tanggal lahir harus sebelum hari ini.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('golongan_darah') && !$this->filled('golongan_darah')) {
            $this->merge(['golongan_darah' => '-']);
        }
    }
}