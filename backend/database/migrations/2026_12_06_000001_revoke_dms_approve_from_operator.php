<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Operator hanya boleh upload dokumen guru, tidak boleh approve/reject.
 * Approve adalah domain Kepsek & Wakasek.
 *
 * Penyebab: operator dibangun dari "semua permission kecuali daftar hitam"
 * dan dms.approve belum ada di daftar hitam. Migrasi ini mencabutnya dari
 * role operator di semua sekolah. Idempotent.
 *
 * down(): sengaja kosong — state sebelumnya adalah bug RBAC.
 */
return new class extends Migration {
    public function up(): void
    {
        $schoolIds = DB::table('schools')->pluck('id');

        foreach ($schoolIds as $schoolId) {
            $roleId = DB::table('roles')
                ->where('school_id', $schoolId)
                ->where('slug', 'operator')
                ->value('id');

            $permId = DB::table('permissions')
                ->where('school_id', $schoolId)
                ->where('slug', 'dms.approve')
                ->value('id');

            if (!$roleId || !$permId) {
                continue;
            }

            DB::table('role_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permId)
                ->delete();
        }
    }

    public function down(): void
    {
        // no-op
    }
};