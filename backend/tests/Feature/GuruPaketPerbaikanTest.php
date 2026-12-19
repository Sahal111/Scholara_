<?php

namespace Tests\Feature;

use App\Http\Requests\Guru\UpdateKepegawaianRequest;
use App\Models\Guru;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Test: Paket perbaikan guru (18 Des 2026).
 *
 * A — Field SK pengangkatan tersimpan lewat update guru + batas instansi 150.
 * B — Validasi tanggal_lahir (1940 s/d kemarin) dan masa_kerja_tahun (0–50).
 * C — Riwayat Diklat: jenis/peran harus sesuai enum DB (huruf kecil),
 *     penyelenggara maks 150, jumlah_jam maks 65535.
 */
class GuruPaketPerbaikanTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = $this->createSchool();
        $this->operator = $this->createUserWithRole($this->school->id, 'operator');
    }

    // ══════════════════════════════════════════════════════════════════════════
    // A — SK PENGANGKATAN
    // ══════════════════════════════════════════════════════════════════════════

    public function test_update_guru_menyimpan_field_sk_pengangkatan(): void
    {
        $guru = $this->createGuru('NUPTK-A01');

        $this->putGuru($guru, [
            'no_sk_pengangkatan' => 'SK/123/2020',
            'tgl_sk_pengangkatan' => '2020-07-01',
            'instansi_pengangkat' => 'Kemenag Kab. Bogor',
        ])->assertStatus(200);

        $this->setTenant($this->school->id);
        $fresh = Guru::find($guru->id);
        $this->assertSame('SK/123/2020', $fresh->no_sk_pengangkatan);
        $this->assertSame('2020-07-01', $fresh->tgl_sk_pengangkatan->toDateString());
        $this->assertSame('Kemenag Kab. Bogor', $fresh->instansi_pengangkat);
    }

    public function test_instansi_pengangkat_maks_150_karakter_di_update_guru(): void
    {
        $guru = $this->createGuru('NUPTK-A02');

        $this->putGuru($guru, ['instansi_pengangkat' => str_repeat('a', 150)])
            ->assertStatus(200);

        $this->putGuru($guru, ['instansi_pengangkat' => str_repeat('a', 151)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['instansi_pengangkat']);
    }

    public function test_update_kepegawaian_request_instansi_maks_150(): void
    {
        $request = new UpdateKepegawaianRequest();

        $ok = Validator::make(
            ['instansi_pengangkat' => str_repeat('a', 150)],
            $request->rules()
        );
        $this->assertTrue($ok->passes(), 'Instansi 150 karakter harus lolos.');

        $gagal = Validator::make(
            ['instansi_pengangkat' => str_repeat('a', 151)],
            $request->rules(),
            $request->messages()
        );
        $this->assertTrue($gagal->fails(), 'Instansi 151 karakter harus ditolak.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    // B — VALIDASI TANGGAL LAHIR & MASA KERJA
    // ══════════════════════════════════════════════════════════════════════════

    public function test_tanggal_lahir_sebelum_atau_pada_1940_ditolak(): void
    {
        $guru = $this->createGuru('NUPTK-B01');

        foreach (['1939-12-31', '1940-01-01'] as $tgl) {
            $this->putGuru($guru, ['tanggal_lahir' => $tgl])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['tanggal_lahir']);
        }
    }

    public function test_tanggal_lahir_hari_ini_atau_masa_depan_ditolak(): void
    {
        $guru = $this->createGuru('NUPTK-B02');

        foreach ([now()->toDateString(), now()->addDay()->toDateString()] as $tgl) {
            $this->putGuru($guru, ['tanggal_lahir' => $tgl])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['tanggal_lahir']);
        }
    }

    public function test_tanggal_lahir_batas_valid_diterima(): void
    {
        $guru = $this->createGuru('NUPTK-B03');

        foreach (['1940-01-02', now()->subDay()->toDateString(), '1985-08-17'] as $tgl) {
            $this->putGuru($guru, ['tanggal_lahir' => $tgl])->assertStatus(200);
        }
    }

    public function test_pesan_error_tanggal_lahir_berbahasa_indonesia(): void
    {
        $guru = $this->createGuru('NUPTK-B04');

        $this->putGuru($guru, ['tanggal_lahir' => '1930-01-01'])
            ->assertStatus(422)
            ->assertJsonPath('errors.tanggal_lahir.0', 'Tanggal lahir tidak valid (minimal tahun 1940).');
    }

    public function test_masa_kerja_di_atas_50_atau_negatif_ditolak(): void
    {
        $guru = $this->createGuru('NUPTK-B05');

        foreach ([51, 60, -1] as $nilai) {
            $this->putGuru($guru, ['masa_kerja_tahun' => $nilai])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['masa_kerja_tahun']);
        }
    }

    public function test_masa_kerja_batas_valid_diterima(): void
    {
        $guru = $this->createGuru('NUPTK-B06');

        foreach ([0, 5, 50] as $nilai) {
            $this->putGuru($guru, ['masa_kerja_tahun' => $nilai])->assertStatus(200);
        }
    }

    public function test_pesan_error_masa_kerja_berbahasa_indonesia(): void
    {
        $guru = $this->createGuru('NUPTK-B07');

        $this->putGuru($guru, ['masa_kerja_tahun' => 60])
            ->assertStatus(422)
            ->assertJsonPath('errors.masa_kerja_tahun.0', 'Masa kerja maksimal 50 tahun.');
    }

    // ══════════════════════════════════════════════════════════════════════════
    // C — RIWAYAT DIKLAT
    // ══════════════════════════════════════════════════════════════════════════

    public function test_diklat_dengan_nilai_enum_valid_berhasil_disimpan(): void
    {
        $guru = $this->createGuru('NUPTK-C01');

        $this->postDiklat($guru, $this->diklatPayload([
            'jenis' => 'bimtek',
            'peran' => 'moderator',
        ]))->assertStatus(201);

        $this->setTenant($this->school->id);
        $this->assertDatabaseHas('guru_diklats', [
            'guru_id' => $guru->id,
            'nama_diklat' => 'Diklat Kurikulum Merdeka',
            'jenis' => 'bimtek',
            'peran' => 'moderator',
        ]);
    }

    public function test_semua_nilai_jenis_enum_diterima(): void
    {
        $guru = $this->createGuru('NUPTK-C02');

        foreach (['diklat', 'bimtek', 'workshop', 'seminar', 'pelatihan', 'kursus'] as $jenis) {
            $this->postDiklat($guru, $this->diklatPayload(['jenis' => $jenis]))
                ->assertStatus(201);
        }
    }

    public function test_semua_nilai_peran_enum_diterima(): void
    {
        $guru = $this->createGuru('NUPTK-C03');

        foreach (['peserta', 'narasumber', 'panitia', 'moderator'] as $peran) {
            $this->postDiklat($guru, $this->diklatPayload(['peran' => $peran]))
                ->assertStatus(201);
        }
    }

    /** Regresi bug 422: frontend lama mengirim "Peserta" (huruf kapital). */
    public function test_peran_huruf_kapital_ditolak(): void
    {
        $guru = $this->createGuru('NUPTK-C04');

        $this->postDiklat($guru, $this->diklatPayload(['peran' => 'Peserta']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['peran']);
    }

    /** Regresi bug 422: frontend lama mengirim "Fungsional" sebagai jenis. */
    public function test_jenis_di_luar_enum_ditolak(): void
    {
        $guru = $this->createGuru('NUPTK-C05');

        foreach (['Fungsional', 'Teknis', 'Diklat'] as $jenis) {
            $this->postDiklat($guru, $this->diklatPayload(['jenis' => $jenis]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['jenis']);
        }
    }

    public function test_penyelenggara_batas_150_karakter(): void
    {
        $guru = $this->createGuru('NUPTK-C06');

        $this->postDiklat($guru, $this->diklatPayload(['penyelenggara' => str_repeat('p', 150)]))
            ->assertStatus(201);

        $this->postDiklat($guru, $this->diklatPayload(['penyelenggara' => str_repeat('p', 151)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['penyelenggara']);
    }

    public function test_jumlah_jam_batas_65535(): void
    {
        $guru = $this->createGuru('NUPTK-C07');

        $this->postDiklat($guru, $this->diklatPayload(['jumlah_jam' => 65535]))
            ->assertStatus(201);

        $this->postDiklat($guru, $this->diklatPayload(['jumlah_jam' => 65536]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jumlah_jam']);
    }

    public function test_tanggal_selesai_sebelum_mulai_ditolak(): void
    {
        $guru = $this->createGuru('NUPTK-C08');

        $this->postDiklat($guru, $this->diklatPayload([
            'tanggal_mulai' => '2026-12-31',
            'tanggal_selesai' => '2026-12-06',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_selesai']);
    }

    public function test_diklat_bisa_diedit_dengan_nilai_enum_valid(): void
    {
        $guru = $this->createGuru('NUPTK-C09');

        $id = $this->postDiklat($guru, $this->diklatPayload())
            ->assertStatus(201)
            ->json('data.id');

        $this->actingAs($this->operator)
            ->withHeaders($this->withTenantHeader($this->school->id))
            ->putJson(
                "/api/operator/master-data/guru/{$guru->ulid}/diklat/{$id}",
                $this->diklatPayload(['jenis' => 'workshop', 'peran' => 'narasumber'])
            )
            ->assertStatus(200);

        $this->setTenant($this->school->id);
        $this->assertDatabaseHas('guru_diklats', [
            'id' => $id,
            'jenis' => 'workshop',
            'peran' => 'narasumber',
        ]);
    }

    public function test_pesan_error_diklat_berbahasa_indonesia(): void
    {
        $guru = $this->createGuru('NUPTK-C10');

        $this->postDiklat($guru, $this->diklatPayload(['peran' => 'Peserta']))
            ->assertStatus(422)
            ->assertJsonPath('errors.peran.0', 'Peran tidak valid.');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function createGuru(string $nuptk, string $nama = 'Guru Test'): Guru
    {
        return Guru::withoutGlobalScopes()->create([
            'school_id' => $this->school->id,
            'nuptk' => $nuptk,
            'nama' => $nama,
            'jenis_kelamin' => 'L',
            'tanggal_lahir' => '1990-01-01',
            'jenis_ptk' => 'Guru Tetap',
            'status_kepegawaian' => 'PNS',
        ]);
    }

    private function putGuru(Guru $guru, array $data)
    {
        return $this
            ->actingAs($this->operator)
            ->withHeaders($this->withTenantHeader($this->school->id))
            ->putJson("/api/operator/master-data/guru/{$guru->ulid}", $data);
    }

    private function postDiklat(Guru $guru, array $data)
    {
        return $this
            ->actingAs($this->operator)
            ->withHeaders($this->withTenantHeader($this->school->id))
            ->postJson("/api/operator/master-data/guru/{$guru->ulid}/diklat", $data);
    }

    private function diklatPayload(array $override = []): array
    {
        return array_merge([
            'nama_diklat' => 'Diklat Kurikulum Merdeka',
            'penyelenggara' => 'Kemdikbud',
            'jenis' => 'diklat',
            'tingkat' => 'Kabupaten/Kota',
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-31',
            'jumlah_jam' => 23,
            'peran' => 'peserta',
        ], $override);
    }
}
