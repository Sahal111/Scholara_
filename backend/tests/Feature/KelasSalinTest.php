<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class KelasSalinTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/operator/master-data/kelas/salin';

    private int $schoolId;
    private int $kurikulumId;
    private array $asal;
    private array $tujuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schoolId = $this->createSchool(['nama' => 'SMA A', 'jenjang' => 'menengah_atas'])->id;

        $this->asal = $this->tahunAjaran($this->schoolId, '2027/2028');
        $this->tujuan = $this->tahunAjaran($this->schoolId, '2028/2029');

        $this->kurikulumId = DB::table('kurikulums')->insertGetId([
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

        // Kurikulum terdaftar di TA asal dan TA tujuan (semua tingkat SMA).
        foreach ([$this->asal['id'], $this->tujuan['id']] as $taId) {
            $this->daftarkan($taId);
        }
    }

    public function test_pratinjau_menaikkan_tingkat_dan_nama_tanpa_menulis(): void
    {
        $this->kelas('10 IPS 1', 10, ['kapasitas' => 30, 'ruangan' => 'R-101']);
        $this->kelas('XI IPA 2', 11);
        $this->kelas('12 IPS 1', 12);
        $this->login(['master_data.kelas.manage']);

        $res = $this->postJson(self::URL, $this->payload(['dry_run' => true]))->assertOk();

        $nama = collect($res->json('data.disalin'))->pluck('nama_tujuan', 'nama_asal');
        $this->assertSame('11 IPS 1', $nama['10 IPS 1']);
        $this->assertSame('XII IPA 2', $nama['XI IPA 2']);

        $dilewati = $res->json('data.dilewati');
        $this->assertCount(1, $dilewati);
        $this->assertSame('12 IPS 1', $dilewati[0]['nama_kelas']);

        $this->assertSame(0, DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->count());
    }

    public function test_salin_membuat_kelas_tanpa_wali_dan_membawa_data_kelas(): void
    {
        $waliId = $this->guruId();
        $this->kelas('10 IPS 1', 10, ['kapasitas' => 32, 'ruangan' => 'R-101', 'wali_kelas_id' => $waliId]);
        $this->login(['master_data.kelas.manage']);

        $res = $this->postJson(self::URL, $this->payload())->assertOk();
        $this->assertCount(1, $res->json('data.disalin'));

        $baru = DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->first();
        $this->assertNotNull($baru);
        $this->assertSame('11 IPS 1', $baru->nama_kelas);
        $this->assertSame(11, (int) $baru->tingkat);
        $this->assertNull($baru->wali_kelas_id);
        $this->assertSame(32, (int) $baru->kapasitas);
        $this->assertSame('R-101', $baru->ruangan);
        $this->assertSame($this->kurikulumId, (int) $baru->kurikulum_id);
        $this->assertSame($this->schoolId, (int) $baru->school_id);
    }

    public function test_salin_dua_kali_melewati_nama_yang_sudah_ada(): void
    {
        $this->kelas('10 IPS 1', 10);
        $this->login(['master_data.kelas.manage']);

        $this->postJson(self::URL, $this->payload())->assertOk();
        $res = $this->postJson(self::URL, $this->payload())->assertOk();

        $this->assertCount(0, $res->json('data.disalin'));
        $this->assertCount(1, $res->json('data.dilewati'));
        $this->assertSame(1, DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->count());
    }

    public function test_mode_tetap_menyalin_tingkat_apa_adanya(): void
    {
        $this->kelas('12 IPS 1', 12);
        $this->login(['master_data.kelas.manage']);

        $res = $this->postJson(self::URL, $this->payload(['mode_tingkat' => 'tetap']))->assertOk();

        $this->assertCount(1, $res->json('data.disalin'));
        $baru = DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->first();
        $this->assertSame('12 IPS 1', $baru->nama_kelas);
        $this->assertSame(12, (int) $baru->tingkat);
    }

    public function test_item_memilih_kelas_dan_menimpa_nama_serta_tingkat(): void
    {
        $a = $this->kelas('10 IPS 1', 10);
        $this->kelas('10 IPS 2', 10);
        $this->login(['master_data.kelas.manage']);

        $this->postJson(self::URL, $this->payload([
            'items' => [['kelas_id' => $a, 'tingkat' => 12, 'nama_kelas' => 'Kelas Khusus']],
        ]))->assertOk();

        $rows = DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Kelas Khusus', $rows[0]->nama_kelas);
        $this->assertSame(12, (int) $rows[0]->tingkat);
    }

    public function test_kurikulum_belum_terdaftar_di_ta_tujuan_dilewati(): void
    {
        DB::table('kurikulum_tahun_ajarans')->where('tahun_ajaran_id', $this->tujuan['id'])->delete();
        $this->kelas('10 IPS 1', 10);
        $this->login(['master_data.kelas.manage']);

        $res = $this->postJson(self::URL, $this->payload())->assertOk();

        $this->assertCount(0, $res->json('data.disalin'));
        $this->assertStringContainsString('belum didaftarkan', $res->json('data.dilewati.0.alasan'));
        $this->assertSame(0, DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->count());
    }

    public function test_kelas_nonaktif_dan_terhapus_tidak_disalin(): void
    {
        $this->kelas('10 IPS 1', 10, ['is_active' => false]);
        $this->kelas('10 IPS 2', 10, ['deleted_at' => now()]);
        $this->login(['master_data.kelas.manage']);

        $res = $this->postJson(self::URL, $this->payload())->assertOk();

        $this->assertCount(0, $res->json('data.disalin'));
        $this->assertCount(0, $res->json('data.dilewati'));
    }

    public function test_tanpa_izin_manage_ditolak(): void
    {
        $this->kelas('10 IPS 1', 10);
        $this->login(['master_data.kelas.view']);

        $this->postJson(self::URL, $this->payload())->assertStatus(403);
    }

    public function test_tahun_ajaran_tujuan_selesai_ditolak(): void
    {
        DB::table('tahun_ajarans')->where('id', $this->tujuan['id'])->update(['status' => 'completed']);
        $this->kelas('10 IPS 1', 10);
        $this->login(['master_data.kelas.manage']);

        $this->postJson(self::URL, $this->payload())->assertStatus(422);
        $this->assertSame(0, DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->count());
    }

    public function test_tahun_ajaran_sekolah_lain_ditolak(): void
    {
        $sekolahLain = $this->createSchool(['nama' => 'SMA B'])->id;
        $taLain = $this->tahunAjaran($sekolahLain, '2026/2027');
        $this->login(['master_data.kelas.manage']);

        $this->postJson(self::URL, [
            'tahun_ajaran_asal_ulid' => $taLain['ulid'],
            'tahun_ajaran_tujuan_ulid' => $this->tujuan['ulid'],
        ])->assertStatus(404);
    }

    public function test_salin_membawa_ruang(): void
    {
        $ruangId = DB::table('ruangs')->insertGetId([
            'ulid' => (string) Str::ulid(),
            'school_id' => $this->schoolId,
            'nama' => 'Lab 1',
            'jenis' => 'laboratorium',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->kelas('10 IPS 1', 10, ['ruang_id' => $ruangId, 'ruangan' => 'Lab 1']);
        $this->login(['master_data.kelas.manage']);

        $this->postJson(self::URL, $this->payload())->assertOk();

        $baru = DB::table('kelas')->where('tahun_ajaran_id', $this->tujuan['id'])->first();
        $this->assertSame($ruangId, (int) $baru->ruang_id);
        $this->assertSame('Lab 1', $baru->ruangan);
    }
    
    // ── helper ───────────────────────────────────────────────────────────────

    private function payload(array $extra = []): array
    {
        return array_merge([
            'tahun_ajaran_asal_ulid' => $this->asal['ulid'],
            'tahun_ajaran_tujuan_ulid' => $this->tujuan['ulid'],
        ], $extra);
    }

    private function login(array $permissions): void
    {
        $user = $this->createUserWithRole($this->schoolId, 'wakasek');
        $this->grantPermissions($this->schoolId, $user->roles()->first(), $permissions);
        $this->actingAs($user, 'sanctum');
        $this->setTenant($this->schoolId);
    }

    private function daftarkan(int $taId): void
    {
        DB::table('kurikulum_tahun_ajarans')->insert([
            'ulid' => (string) Str::ulid(),
            'school_id' => $this->schoolId,
            'kurikulum_id' => $this->kurikulumId,
            'tahun_ajaran_id' => $taId,
            'semester_id' => null,
            'tingkat_kelas' => json_encode([10, 11, 12]),
            'is_active' => true,
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function kelas(string $nama, int $tingkat, array $extra = []): int
    {
        return DB::table('kelas')->insertGetId(array_merge([
            'school_id' => $this->schoolId,
            'tahun_ajaran_id' => $this->asal['id'],
            'nama_kelas' => $nama,
            'tingkat' => $tingkat,
            'kurikulum' => 'Merdeka',
            'kurikulum_id' => $this->kurikulumId,
            'kapasitas' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));
    }

    private function guruId(): int
    {
        return DB::table('gurus')->insertGetId([
            'ulid' => (string) \Illuminate\Support\Str::ulid(),
            'school_id' => $this->schoolId,
            'nama' => 'Guru Uji',
            'nuptk' => (string) random_int(1000000000000000, 9999999999999999),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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