<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * master_data.ruang.view  → operator, wakasek, kepsek
 * master_data.ruang.manage → operator saja (ruang = data fisik/sarpras)
 * Idempotent.
 */
return new class extends Migration {
    public function up(): void
    {
        $schoolIds = DB::table('schools')->whereNull('deleted_at')->pluck('id');

        foreach ($schoolIds as $schoolId) {
            $view = $this->permission($schoolId, 'master_data.ruang.view', 'Lihat Ruang');
            $manage = $this->permission($schoolId, 'master_data.ruang.manage', 'Kelola Ruang');

            $this->assign($schoolId, 'operator', [$view, $manage]);
            $this->assign($schoolId, 'wakasek', [$view]);
            $this->assign($schoolId, 'kepsek', [$view]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')
            ->whereIn('slug', ['master_data.ruang.view', 'master_data.ruang.manage'])
            ->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }

    private function permission(int $schoolId, string $slug, string $nama): int
    {
        $id = DB::table('permissions')->where('school_id', $schoolId)->where('slug', $slug)->value('id');

        return $id ?: DB::table('permissions')->insertGetId([
            'school_id' => $schoolId,
            'slug' => $slug,
            'nama' => $nama,
            'modul' => 'master_data',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assign(int $schoolId, string $roleSlug, array $permissionIds): void
    {
        $roleId = DB::table('roles')->where('school_id', $schoolId)->where('slug', $roleSlug)->value('id');
        if (!$roleId) {
            return;
        }

        foreach ($permissionIds as $permissionId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'school_id' => $schoolId,
            ]);
        }
    }
};