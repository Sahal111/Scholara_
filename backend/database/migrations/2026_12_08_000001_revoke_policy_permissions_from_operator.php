<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cabut izin "kebijakan akademik" dari role operator di semua sekolah.
 *
 * Katalog (RbacCatalog) sudah melarang operator, tapi data lama di DB masih
 * menyimpan izin tersebut (drift), sehingga operator masih melihat tombol
 * Tambah Kelas dsb. Migration ini menyamakan DB dengan katalog. Idempotent.
 */
return new class extends Migration {

    private array $operatorBlacklist = [
        'master_data.kelas.manage',
        'master_data.mapel.manage',
        'master_data.program.manage',
        'master_data.kurikulum.manage',
        'akademik.jadwal.manage',
        'akademik.kalender.manage',
        'akademik.rapor.manage',
    ];

    public function up(): void
    {
        $schoolIds = DB::table('schools')->whereNull('deleted_at')->pluck('id');

        foreach ($schoolIds as $schoolId) {
            $operatorRoleId = DB::table('roles')
                ->where('school_id', $schoolId)
                ->where('slug', 'operator')
                ->value('id');

            if (!$operatorRoleId) {
                continue;
            }

            $permIds = DB::table('permissions')
                ->where('school_id', $schoolId)
                ->whereIn('slug', $this->operatorBlacklist)
                ->pluck('id');

            DB::table('role_permissions')
                ->where('role_id', $operatorRoleId)
                ->whereIn('permission_id', $permIds)
                ->delete();
        }
    }

    public function down(): void
    {
        // Tidak di-rollback: izin diatur ulang lewat seeder/sync permission.
    }
};