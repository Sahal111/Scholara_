<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class KurikulumSalinTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/operator/master-data/kurikulum/tahun-ajaran/salin-implementasi';

    private int $schoolId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schoolId = $this->createSchool(['nama' => 'SMA A'])->id;
    }

    public function test_pratinjau_tidak_menulis_apa_pun(): void
    {
        [$asal, $tujuan] = $this->siapkan();
        $this->login(['master_data.kurikulum.manage']);

        $res = $this->postJson(self::URL, [
            'tahun_ajaran_asal_ulid' => $asal,
            'tahun_ajaran_tujuan_ulid' => $tujuan,
            'dry_run' => true,
        ])->assertOk();

        $this->assertTrue($res->json('data.dry_run'));
        $this->assertCount(1, $res->json('data.disalin'));
        $this->assertSame(1, DB::table('kurikulum_tahun_ajarans')->count()); // hanya sumber
        $this->assertSame(2, DB::table('kurikulum_strukturs')->count());
    }

    public function test_salin_membuat_implementasi_draft_dan_struktur(): void
    {
        [$asal, $tujuan, $tujuanId] = $this->siapkan();
        $this->login(['master_data.kurikulum.manage']);

        $this->postJson(self::URL, [
            'tahun_ajaran_asal_ulid' => $asal,
            'tahun_ajaran_tujuan_ulid' => $tujuan,
        ])->assertOk();

        $impl = DB::table('kurikulum_tahun_ajarans')->where('tahun_ajaran_id', $tujuanId)->first();
        $this->assertNotNull($impl);
        $this->assertSame('draft', $impl->status);
        $this->assertSame([10, 11], json_decode($impl->tingkat_kelas, true));
        $this->assertSame(2, DB::table('kurikulum_strukturs')
            ->where('kurikulum_tahun_ajaran_id', $impl->id)->count());
    }

    public function test_salin_dua_kali_melewati_yang_sudah_ada(): void
    {
        [$asal, $tujuan, $tujuanId] = $this->siapkan();
        $this->login(['master_data.kurikulum.manage']);
        $payload = ['tahun_ajaran_asal_ulid' => $asal, 'tahun_ajaran_tujuan_ulid' => $tujuan];

        $this->postJson(self::URL, $payload)->assertOk();
        $res = $this->postJson(self::URL, $payload)->assertOk();

        $this->assertCount(0, $res->json('data.disalin'));
        $this->assertCount(1, $res->json('data.dilewati'));
        $this->assertSame(1, DB::table('kurikulum_tahun_ajarans')
            ->where('tahun_ajaran_id', $tujuanId)->count());
    }

    public function test_implementasi_nonaktif_tidak_disalin(): void
    {
        [$asal, $tujuan, $tujuanId] = $this->siapkan();
        DB::table('kurikulum_tahun_ajarans')->update(['is_active' => false]);
        $this->login(['master_data.kurikulum.manage']);

        $res = $this->postJson(self::URL, [
            'tahun_ajaran_asal_ulid' => $asal,
            'tahun_ajaran_tujuan_ulid' => $tujuan,
        ])->assertOk();

        $this->assertCount(0, $res->json('data.disalin'));
        $this->assertSame(0, DB::table('kurikulum_tahun_ajarans')
            ->where('tahun_ajaran_id', $tujuanId)->count());
    }

    public function test_tanpa_izin_manage_ditolak(): void
    {
        [$asal, $tujuan] = $this->siapkan();
        $this->login(['master_data.kurikulum.view']);

        $this->postJson(self::URL, [
            'tahun_ajaran_asal_ulid' => $asal,
            'tahun_ajaran_tujuan_ulid' => $tujuan,
        ])->assertStatus(403);
    }

    public function test_tahun_ajaran_sekolah_lain_ditolak(): void
    {
        [, $tujuan] = $this->siapkan();
        $sekolahLain = $this->createSchool(['nama' => 'SMA B'])->id;
        $taLain = $this->tahunAjaran($sekolahLain, '2026/2027');
        $this->login(['master_data.kurikulum.manage']);

        $this->postJson(self::URL, [
            'tahun_ajaran_asal_ulid' => $taLain['ulid'],
            'tahun_ajaran_tujuan_ulid' => $tujuan,
        ])->assertStatus(404);
    }

    // ── helper ───────────────────────────────────────────────────────────────

    private function login(array $permissions): void
    {
        $user = $this->createUserWithRole($this->schoolId, 'wakasek');
        $this->grantPermissions($this->schoolId, $user->roles()->first(), $permissions);
        $this->actingAs($user, 'sanctum');
        $this->setTenant($this->schoolId);
    }

    /** @return array{0:string,1:string,2:int} [ulid asal, ulid tujuan, id tujuan] */
    private function siapkan(): array
    {
        $asal = $this->tahunAjaran($this->schoolId, '2027/2028');
        $tujuan = $this->tahunAjaran($this->schoolId, '2028/2029');

        $kurikulumId = DB::table('kurikulums')->insertGetId([
            'school_id' => $this->schoolId,
            'ulid' => (string) Str::ulid(),
            'nama' => 'Kurikulum Uji',
            'kode' => 'KUR_' . Str::random(6),
            'jenis' => 'nasional',
            'tahun_berlaku' => 2023,
            'is_platform_default' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $implId = DB::table('kurikulum_tahun_ajarans')->insertGetId([
            'ulid' => (string) Str::ulid(),
            'school_id' => $this->schoolId,
            'kurikulum_id' => $kurikulumId,
            'tahun_ajaran_id' => $asal['id'],
            'semester_id' => null,
            'tingkat_kelas' => json_encode([10, 11]),
            'is_active' => true,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['Matematika', 'Fisika'] as $nama) {
            $mapelId = DB::table('mapels')->insertGetId([
                'school_id' => $this->schoolId,
                'ulid' => (string) Str::ulid(),
                'nama_mapel' => $nama,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('kurikulum_strukturs')->insert([
                'ulid' => (string) Str::ulid(),
                'school_id' => $this->schoolId,
                'kurikulum_tahun_ajaran_id' => $implId,
                'tingkat' => 10,
                'program_pendidikan_id' => null,
                'mapel_id' => $mapelId,
                'alokasi_jp_minggu' => 4,
                'jenis_komponen' => 'intrakurikuler',
                'is_wajib' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$asal['ulid'], $tujuan['ulid'], $tujuan['id']];
    }

    /** @return array{id:int,ulid:string} */
    private function tahunAjaran(int $schoolId, string $tahun): array
    {
        $ulid = (string) Str::ulid();
        $id = DB::table('tahun_ajarans')->insertGetId([
            'school_id' => $schoolId,
            'ulid' => $ulid,
            'tahun' => $tahun,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, 'ulid' => $ulid];
    }
}