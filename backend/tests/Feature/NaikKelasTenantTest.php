<?php
namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NaikKelasTenantTest extends TestCase
{
    use RefreshDatabase;

    private function ta(int $sid): int
    {
        return DB::table('tahun_ajarans')->insertGetId(['school_id' => $sid, 'tahun' => '2026/2027', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    private function kelas(int $sid, int $ta, string $nama): int
    {
        return DB::table('kelas')->insertGetId(['school_id' => $sid, 'tahun_ajaran_id' => $ta, 'nama_kelas' => $nama, 'tingkat' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
    private function siswaDiKelas(int $sid, int $ta, int $kelas, string $nisn): int
    {
        $siswa = DB::table('siswas')->insertGetId(['school_id' => $sid, 'ulid' => Str::ulid()->toBase32(), 'nisn' => $nisn, 'nama' => 'Siswa ' . $nisn, 'jenis_kelamin' => 'L', 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('riwayat_kelas')->insertGetId(['school_id' => $sid, 'siswa_id' => $siswa, 'kelas_id' => $kelas, 'tahun_ajaran_id' => $ta, 'tanggal_masuk' => now()->toDateString(), 'jenis_perubahan' => 'masuk_baru', 'created_at' => now(), 'updated_at' => now()]);
    }
    private function operatorA($school): void
    {
        $user = $this->createUserWithRole($school->id, 'operator');
        $role = Role::withoutGlobalScopes()->where('school_id', $school->id)->where('slug', 'operator')->first();
        $this->grantPermissions($school->id, $role, ['master_data.kelas.manage']);
        $this->actingAs($user, 'sanctum');
        $this->setTenant($school->id);
    }

    public function test_kelas_asal_sekolah_lain_ditolak(): void
    {
        $a = $this->createSchool();
        $b = $this->createSchool();
        [$taA, $taB] = [$this->ta($a->id), $this->ta($b->id)];
        $kA = $this->kelas($a->id, $taA, '1-A');
        $kB = $this->kelas($b->id, $taB, '1-B');
        $rB = $this->siswaDiKelas($b->id, $taB, $kB, '0000000002');
        $this->operatorA($a);

        // kelas_id wajib string (rule 'string' di request)
        $this->postJson(
            '/api/operator/master-data/naik-kelas/proses',
            ['kelas_id_asal' => (string) $kB, 'kelas_id_tujuan' => (string) $kA]
        )->assertNotFound();

        $this->assertNull(DB::table('riwayat_kelas')->where('id', $rB)->value('tanggal_keluar'));
    }

    public function test_kelas_tujuan_sekolah_lain_ditolak(): void
    {
        $a = $this->createSchool();
        $b = $this->createSchool();
        [$taA, $taB] = [$this->ta($a->id), $this->ta($b->id)];
        $kA = $this->kelas($a->id, $taA, '1-A');
        $kB = $this->kelas($b->id, $taB, '2-B');
        $rA = $this->siswaDiKelas($a->id, $taA, $kA, '0000000001');
        $this->operatorA($a);

        $this->postJson(
            '/api/operator/master-data/naik-kelas/proses',
            ['kelas_id_asal' => (string) $kA, 'kelas_id_tujuan' => (string) $kB]
        )->assertNotFound();

        $this->assertNull(DB::table('riwayat_kelas')->where('id', $rA)->value('tanggal_keluar'));
    }

    public function test_naik_kelas_normal_mengisi_school_id(): void
    {
        $a = $this->createSchool();
        $taA = $this->ta($a->id);
        $k1 = $this->kelas($a->id, $taA, '1-A');
        $k2 = $this->kelas($a->id, $taA, '2-A');
        $this->siswaDiKelas($a->id, $taA, $k1, '0000000001');
        $this->operatorA($a);

        $this->postJson(
            '/api/operator/master-data/naik-kelas/proses',
            ['kelas_id_asal' => (string) $k1, 'kelas_id_tujuan' => (string) $k2]
        )->assertOk()->assertJson(['berhasil' => 1]);

        $this->assertEquals($a->id, DB::table('riwayat_kelas')->where('kelas_id', $k2)->value('school_id'));  // butuh Paket 2
    }
}