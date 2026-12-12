<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RuangTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/operator/master-data/ruang';

    private int $schoolId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schoolId = $this->createSchool(['nama' => 'SMA A'])->id;
    }

    public function test_operator_membuat_mengubah_dan_menghapus_ruang(): void
    {
        $this->login('operator', ['master_data.ruang.view', 'master_data.ruang.manage']);

        $res = $this->postJson(self::URL, ['nama' => 'Lab Komputer', 'jenis' => 'laboratorium', 'kapasitas' => 36])
            ->assertStatus(201);
        $ulid = $res->json('data.ulid');
        $this->assertSame($this->schoolId, (int) DB::table('ruangs')->where('ulid', $ulid)->value('school_id'));

        $this->putJson(self::URL . "/{$ulid}", ['nama' => 'Lab Komputer 1', 'jenis' => 'laboratorium'])
            ->assertOk();
        $this->assertSame('Lab Komputer 1', DB::table('ruangs')->where('ulid', $ulid)->value('nama'));

        $this->deleteJson(self::URL . "/{$ulid}")->assertOk();
        $this->assertNotNull(DB::table('ruangs')->where('ulid', $ulid)->value('deleted_at'));
    }

    public function test_nama_ganda_dan_jenis_tidak_dikenal_ditolak(): void
    {
        $this->login('operator', ['master_data.ruang.view', 'master_data.ruang.manage']);
        $this->postJson(self::URL, ['nama' => 'R-101', 'jenis' => 'kelas'])->assertStatus(201);

        $this->postJson(self::URL, ['nama' => 'R-101', 'jenis' => 'kelas'])->assertStatus(422);
        $this->postJson(self::URL, ['nama' => 'R-102', 'jenis' => 'gudang'])->assertStatus(422);
    }

    public function test_hapus_ditolak_jika_masih_dipakai_kelas(): void
    {
        $this->login('operator', ['master_data.ruang.view', 'master_data.ruang.manage']);
        $ulid = $this->postJson(self::URL, ['nama' => 'R-101', 'jenis' => 'kelas'])->json('data.ulid');
        $ruangId = DB::table('ruangs')->where('ulid', $ulid)->value('id');
        $this->kelasDenganRuang($ruangId);

        $res = $this->deleteJson(self::URL . "/{$ulid}")->assertStatus(422);
        $this->assertSame('RUANG_DIPAKAI', $res->json('error.code') ?? $res->json('code'));
        $this->assertNull(DB::table('ruangs')->where('ulid', $ulid)->value('deleted_at'));
    }

    public function test_wakasek_hanya_bisa_melihat(): void
    {
        $this->login('wakasek', ['master_data.ruang.view']);

        $this->getJson(self::URL)->assertOk();
        $this->postJson(self::URL, ['nama' => 'R-101', 'jenis' => 'kelas'])->assertStatus(403);
    }

    public function test_ruang_sekolah_lain_tidak_bocor(): void
    {
        $lain = $this->createSchool(['nama' => 'SMA B'])->id;
        DB::table('ruangs')->insert([
            'ulid' => (string) Str::ulid(),
            'school_id' => $lain,
            'nama' => 'Ruang B',
            'jenis' => 'kelas',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->login('operator', ['master_data.ruang.view', 'master_data.ruang.manage']);

        $res = $this->getJson(self::URL)->assertOk();
        $this->assertCount(0, $res->json('data'));
    }

    // ── helper ───────────────────────────────────────────────────────────────

    private function login(string $role, array $permissions): void
    {
        $user = $this->createUserWithRole($this->schoolId, $role);
        $this->grantPermissions($this->schoolId, $user->roles()->first(), $permissions);
        $this->actingAs($user, 'sanctum');
        $this->setTenant($this->schoolId);
    }

    private function kelasDenganRuang(int $ruangId): void
    {
        $taId = DB::table('tahun_ajarans')->insertGetId([
            'school_id' => $this->schoolId,
            'ulid' => (string) Str::ulid(),
            'tahun' => '2028/2029',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('kelas')->insert([
            'school_id' => $this->schoolId,
            'tahun_ajaran_id' => $taId,
            'nama_kelas' => '10 IPS 1',
            'tingkat' => 10,
            'kurikulum' => 'Merdeka',
            'ruang_id' => $ruangId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}