<?php

namespace App\Models;

use App\Traits\HasSchoolScope;
use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int         $id
 * @property string      $ulid
 * @property int         $school_id
 * @property string|null $kode
 * @property string      $nama
 * @property string      $jenis
 * @property int|null    $kapasitas
 * @property string|null $gedung
 * @property string|null $keterangan
 * @property bool        $is_active
 */
class Ruang extends Model
{
    use SoftDeletes, HasSchoolScope, HasUlid;

    protected $table = 'ruangs';

    /** Disimpan sebagai varchar (bukan enum DB) — tambah jenis baru cukup di sini. */
    public const JENIS = [
        'kelas' => 'Ruang Kelas',
        'laboratorium' => 'Laboratorium',
        'perpustakaan' => 'Perpustakaan',
        'aula' => 'Aula / Serbaguna',
        'ruang_guru' => 'Ruang Guru',
        'lainnya' => 'Lainnya',
    ];

    protected $fillable = [
        'kode',
        'nama',
        'jenis',
        'kapasitas',
        'gedung',
        'keterangan',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'kapasitas' => 'integer',
    ];

    public function kelas(): HasMany
    {
        return $this->hasMany(Kelas::class, 'ruang_id');
    }
}