<?php

namespace App\Models;

use App\Traits\HasSchoolScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GuruAnak extends Model
{
    use SoftDeletes, HasSchoolScope;
    protected $table = 'guru_anaks';

    protected $fillable = [
        'guru_id',
        'nama',
        'jenis_kelamin',
        'tanggal_lahir',
        'urutan',
        'keterangan',
    ];

    protected $casts = ['tanggal_lahir' => 'date'];

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }
}