<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Master Ruang (data fisik sekolah) + kelas.ruang_id.
 * Kolom string lama kelas.ruangan DIPERTAHANKAN (cadangan & tampilan lama).
 * Backfill: tiap nilai ruangan unik per sekolah dijadikan satu ruang, lalu kelas ditautkan.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ruangs', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('kode', 20)->nullable();
            $table->string('nama', 100);
            $table->string('jenis', 30)->default('kelas');
            $table->unsignedSmallInteger('kapasitas')->nullable();
            $table->string('gedung', 100)->nullable();
            $table->text('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['school_id', 'nama'], 'uq_ruangs_school_nama');
            $table->index(['school_id', 'jenis', 'is_active'], 'idx_ruangs_school_jenis_aktif');
        });

        Schema::table('kelas', function (Blueprint $table) {
            $table->foreignId('ruang_id')->nullable()->after('ruangan')
                ->constrained('ruangs')->restrictOnDelete();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ruang_id');
        });
        Schema::dropIfExists('ruangs');
    }

    private function backfill(): void
    {
        $pasangan = DB::table('kelas')
            ->whereNotNull('ruangan')
            ->whereRaw("TRIM(ruangan) <> ''")
            ->select('school_id', DB::raw('TRIM(ruangan) as nama'))
            ->distinct()
            ->get();

        foreach ($pasangan as $p) {
            $nama = mb_substr($p->nama, 0, 100);

            $ruangId = DB::table('ruangs')
                ->where('school_id', $p->school_id)
                ->where('nama', $nama)
                ->value('id');

            if (!$ruangId) {
                $ruangId = DB::table('ruangs')->insertGetId([
                    'ulid' => (string) Str::ulid(),
                    'school_id' => $p->school_id,
                    'nama' => $nama,
                    'jenis' => 'kelas',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('kelas')
                ->where('school_id', $p->school_id)
                ->whereRaw('TRIM(ruangan) = ?', [$p->nama])
                ->update(['ruang_id' => $ruangId]);
        }
    }
};