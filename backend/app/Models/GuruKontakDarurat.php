<?php

namespace App\Models;

use App\Traits\HasSchoolScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GuruKontakDarurat extends Model
{
    use SoftDeletes, HasSchoolScope;
    protected $table = 'guru_kontak_darurat';

    protected $fillable = [
        'guru_id',
        'nama',
        'hubungan',
        'no_hp',
        'alamat',
        'is_primary',
    ];

    protected $casts = ['is_primary' => 'boolean'];

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }
}