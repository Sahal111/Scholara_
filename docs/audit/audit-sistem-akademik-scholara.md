# Audit Menyeluruh Sistem Akademik Scholara

> **Tanggal Audit:** 28 November 2026  
> **Metode:** Analisis statis kode sumber (backend Laravel + frontend React)  
> **Cakupan:** Tahun Ajaran, Kurikulum, Program Pendidikan, Mata Pelajaran, Kelas, Rombongan Belajar, serta seluruh Role  
> **Prinsip:** Berdasarkan implementasi aktual — tidak ada asumsi atau fitur yang dikarang

---

## Daftar Isi

1. [Gambaran Umum Arsitektur](#1-gambaran-umum-arsitektur)
2. [Diagram Relasi Entitas Akademik](#2-diagram-relasi-entitas-akademik)
3. [Struktur Database](#3-struktur-database)
4. [Model Eloquent & Relasi](#4-model-eloquent--relasi)
5. [Modul Tahun Ajaran](#5-modul-tahun-ajaran)
6. [Modul Kurikulum](#6-modul-kurikulum)
7. [Modul Program Pendidikan](#7-modul-program-pendidikan)
8. [Modul Mata Pelajaran](#8-modul-mata-pelajaran)
9. [Modul Kelas](#9-modul-kelas)
10. [Modul Rombongan Belajar (Rombel)](#10-modul-rombongan-belajar-rombel)
11. [Alur Proses Akademik](#11-alur-proses-akademik)
12. [Sistem RBAC & Seluruh Role](#12-sistem-rbac--seluruh-role)
13. [Matriks Akses Seluruh Role](#13-matriks-akses-seluruh-role)
14. [Daftar API Endpoint](#14-daftar-api-endpoint)
15. [Temuan Masalah & Inkonsistensi](#15-temuan-masalah--inkonsistensi)
16. [Ketergantungan Antarfitur](#16-ketergantungan-antarfitur)
17. [Kesimpulan Kondisi Sistem](#17-kesimpulan-kondisi-sistem)

---

## 1. Gambaran Umum Arsitektur

### Tech Stack

| Layer | Teknologi |
|---|---|
| **Backend** | Laravel (PHP) dengan Sanctum authentication |
| **Frontend** | React (JSX) dengan React Router, Axios |
| **Database** | MySQL/MariaDB (relasional) |
| **Auth** | Token-based (Sanctum), RBAC custom |
| **Multi-tenant** | Column-based (`school_id` per tabel) |

### Arsitektur Aplikasi

```
┌──────────────────────────────────────────────────────────┐
│                    FRONTEND (React)                       │
│  ┌─────────┐  ┌──────────┐  ┌────────────┐  ┌─────────┐│
│  │  Pages   │  │  Hooks   │  │  Shared    │  │ Context ││
│  │ per-role │  │ (API svc)│  │ Components │  │ (Auth)  ││
│  └────┬─────┘  └────┬─────┘  └────────────┘  └─────────┘│
│       │              │                                    │
│       └──────────────┘                                    │
│              │ Axios + Bearer Token                       │
└──────────────┼────────────────────────────────────────────┘
               │ HTTP API
┌──────────────┼────────────────────────────────────────────┐
│              ▼       BACKEND (Laravel)                    │
│  ┌────────────────┐  ┌────────────┐  ┌──────────────────┐│
│  │   Middleware    │  │ Controller │  │     Model        ││
│  │ auth:sanctum   │→ │ (inline    │→ │   (Eloquent +    ││
│  │ check.school   │  │ validation)│  │    SoftDeletes)  ││
│  │ permission:xxx │  │            │  │                  ││
│  └────────────────┘  └────────────┘  └────────┬─────────┘│
│                                                │          │
│                                      ┌─────────▼────────┐│
│                                      │    Database       ││
│                                      │  (MySQL/MariaDB)  ││
│                                      └──────────────────┘│
└──────────────────────────────────────────────────────────┘
```

### Pola Arsitektur yang Digunakan

- **Tidak ada Service Layer** — Semua business logic langsung di Controller
- **Tidak ada FormRequest** untuk modul akademik — Validasi inline di controller
- **Shared Components** — Tahun Ajaran dan Kurikulum menggunakan komponen bersama dengan prop `rolePrefix`
- **Multi-tenant isolation** — Manual per-query (`where('school_id', ...)`) tanpa global scope otomatis
- **Route Model Binding** — Campuran ULID dan numeric ID (tidak konsisten)

### File-file Utama

| Komponen | Lokasi |
|---|---|
| Routes API | [`backend/routes/api.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/routes/api.php) |
| Middleware | [`backend/app/Http/Middleware/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Middleware) |
| Controllers | [`backend/app/Http/Controllers/MasterData/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData) |
| Models | [`backend/app/Models/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models) |
| Migrations | [`backend/database/migrations/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/database/migrations) |
| Enums | [`backend/app/Enums/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Enums) |
| Frontend Hooks | [`frontend/src/hooks/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks) |
| Frontend Pages | [`frontend/src/pages/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/pages) |
| Shared Components | [`frontend/src/shared/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/shared) |
| Auth Context | [`frontend/src/contexts/AuthContext.jsx`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/contexts/AuthContext.jsx) |

---

## 2. Diagram Relasi Entitas Akademik

```mermaid
erDiagram
    schools ||--o{ tahun_ajarans : "has many"
    schools ||--o{ kurikulums : "has many"
    schools ||--o{ program_pendidikans : "has many"
    schools ||--o{ mapels : "has many"
    schools ||--o{ kelas : "has many"
    schools ||--o{ rombongan_belajars : "has many"

    tahun_ajarans ||--o{ semesters : "has many"
    tahun_ajarans ||--o{ kelas : "has many"
    tahun_ajarans ||--o{ rombongan_belajars : "has many"
    tahun_ajarans ||--o{ plot_guru_mapels : "has many"
    tahun_ajarans ||--o{ kurikulum_tahun_ajarans : "has many"

    kurikulums ||--o{ kurikulum_tahun_ajarans : "has many"
    kurikulums ||--o{ kurikulum_komponen_nilaians : "has many"
    kurikulums ||--o{ kurikulum_jenis_programs : "has many"
    kurikulums ||--o{ program_pendidikans : "has many"
    kurikulums ||--o{ kelas : "has many"
    kurikulums ||--o{ mapels : "has many"

    kurikulum_tahun_ajarans ||--o{ kurikulum_strukturs : "has many"
    kurikulum_strukturs }o--|| mapels : "references"

    program_pendidikans ||--o{ kelas : "has many"
    program_pendidikans ||--o{ mapels : "has many"

    kelas ||--o{ rombongan_belajars : "has many"
    kelas ||--o{ mapel_kelas : "has many"
    kelas ||--o{ plot_guru_mapels : "has many"

    mapels ||--o{ mapel_kelas : "has many"
    mapels ||--o{ plot_guru_mapels : "has many"
    mapels ||--o{ kurikulum_strukturs : "has many"

    rombongan_belajars ||--o{ rombel_siswas : "has many"
    rombongan_belajars }o--o| gurus : "wali kelas"

    rombel_siswas }o--|| siswas : "references"
    plot_guru_mapels }o--|| gurus : "references"
```

### Alur Hierarki Akademik

```
School
  └─► Tahun Ajaran (2026/2027)
        ├─► Semester (Ganjil / Genap)
        ├─► Kurikulum Implementasi (via kurikulum_tahun_ajarans)
        │     └─► Struktur Kurikulum (mapel + tingkat + jam)
        ├─► Kelas (X-IPA-1, VII-A, dll)
        │     ├─► Rombongan Belajar
        │     │     ├─► Siswa (via rombel_siswas)
        │     │     └─► Wali Kelas (guru)
        │     ├─► Mapel-Kelas (via mapel_kelas)
        │     └─► Plot Guru Mapel
        └─► (linked to) Kurikulum, Program Pendidikan
```

---

## 3. Struktur Database

### 3.1 Tabel `tahun_ajarans`

**Migrasi awal:** `2026_08_05_000002_create_akademik_core_tables.php`  
**Migrasi lanjutan:** `2026_08_24_000001`, `2026_09_08_000001`, `2026_09_15_000001`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` |
| `nama` | string(50) | ❌ | — | Contoh: "2026/2027" |
| `slug` | string(100) | ❌ | — | URL-friendly |
| `tanggal_mulai` | date | ❌ | — | |
| `tanggal_selesai` | date | ❌ | — | |
| `status` | enum | ❌ | `'tidak_aktif'` | `aktif`, `tidak_aktif`, `selesai` |
| `deskripsi` | text | ✅ | null | |
| `ulid` | char(26) | ✅ | null | Public identifier |
| `is_arsip` | boolean | ❌ | false | Flag arsip |
| `arsip_at` | timestamp | ✅ | null | Waktu diarsipkan |
| `arsip_oleh` | unsignedBigInteger | ✅ | null | FK → `users.id` |
| `workflow_status` | string(20) | ❌ | `'draft'` | Status workflow |
| `workflow_notes` | text | ✅ | null | Catatan workflow |
| `workflow_updated_by` | unsignedBigInteger | ✅ | null | FK → `users.id` |
| `workflow_updated_at` | timestamp | ✅ | null | |
| `created_by` | unsignedBigInteger | ✅ | null | Audit |
| `updated_by` | unsignedBigInteger | ✅ | null | Audit |
| `created_at` / `updated_at` | timestamps | — | — | |
| `deleted_at` | timestamp | ✅ | null | Soft delete |

**Indexes:** Unique `(school_id, nama)`, Unique `(school_id, slug)`  
**Soft Deletes:** ✅

**Enum `StatusTahunAjaran`** ([`StatusTahunAjaran.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Enums/StatusTahunAjaran.php)):
```
aktif | tidak_aktif | selesai
```

---

### 3.2 Tabel `semesters`

**Migrasi awal:** `2026_08_05_000002`  
**Migrasi lanjutan:** `2026_08_21_000011`, `2026_09_15_000001`, `2026_09_19_000001`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ✅ | null | ⚠️ Nullable — ditambahkan belakangan |
| `tahun_ajaran_id` | unsignedBigInteger | ❌ | — | FK → `tahun_ajarans.id` |
| `nama` | string(50) | ❌ | — | "Ganjil" / "Genap" |
| `tipe` | enum | ❌ | — | `ganjil`, `genap` |
| `tanggal_mulai` | date | ❌ | — | |
| `tanggal_selesai` | date | ❌ | — | |
| `is_aktif` | boolean | ❌ | false | |
| `ulid` | char(26) | ✅ | null | |
| `status` | string(20) | ❌ | `'perencanaan'` | Dari `StatusSemester` enum |
| `created_at` / `updated_at` / `deleted_at` | timestamps | — | — | |

**Soft Deletes:** ✅

**Enum `StatusSemester`** ([`StatusSemester.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Enums/StatusSemester.php)):
```
perencanaan | aktif | selesai | arsip
```

**⚠️ Isu:** `school_id` nullable — record lama bisa memiliki null school_id, berisiko terhadap isolasi multi-tenant.

---

### 3.3 Tabel `kurikulums`

**Migrasi:** `2026_09_03_000001_create_kurikulums_table.php`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` CASCADE |
| `ulid` | char(26) | ❌ | — | Unique |
| `nama` | string(100) | ❌ | — | |
| `kode` | string(30) | ❌ | — | |
| `jenis` | string(30) | ❌ | — | `merdeka`, `k13`, `ktsp`, dll. |
| `jenjang` | string(20) | ❌ | — | `sd`, `smp`, `sma`, `smk` |
| `deskripsi` | text | ✅ | null | |
| `is_nasional` | boolean | ❌ | false | |
| `is_aktif` | boolean | ❌ | true | |
| `tahun_berlaku` | year | ✅ | null | |
| `metadata` | json | ✅ | null | |
| `created_by` / `updated_by` | unsignedBigInteger | ✅ | null | Audit |
| timestamps + softDeletes | — | — | — | |

**Indexes:** Unique `(school_id, kode)` (null-safe)  
**Soft Deletes:** ✅

---

### 3.4 Tabel `kurikulum_tahun_ajarans` (Implementasi)

**Migrasi:** `2026_09_03_000004`, `2026_10_04_000001`, `2026_10_05_000001`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` |
| `kurikulum_id` | unsignedBigInteger | ❌ | — | FK → `kurikulums.id` |
| `tahun_ajaran_id` | unsignedBigInteger | ❌ | — | FK → `tahun_ajarans.id` |
| `ulid` | char(26) | ❌ | — | |
| `status_implementasi` | string(30) | ❌ | `'draft'` | Enum `StatusImplementasiKurikulum` |
| `catatan` | text | ✅ | null | |
| `diterapkan_pada` | date | ✅ | null | |
| `diterapkan_oleh` | unsignedBigInteger | ✅ | null | FK → `users.id` |
| `workflow_status` | string(30) | ❌ | `'draft'` | Status workflow terpisah |
| `workflow_notes` | text | ✅ | null | |
| `workflow_updated_by` | unsignedBigInteger | ✅ | null | |
| `workflow_updated_at` | timestamp | ✅ | null | |
| timestamps | — | — | — | |

**Indexes:** Unique `(school_id, kurikulum_id, tahun_ajaran_id)`  
**Soft Deletes:** ❌ — **Tidak ada soft delete!**

**Enum `StatusImplementasiKurikulum`** ([`StatusImplementasiKurikulum.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Enums/StatusImplementasiKurikulum.php)):
```
draft | diajukan | disetujui | aktif | nonaktif | revisi
```

**⚠️ Isu kritis:** Memiliki DUA kolom status — `status_implementasi` DAN `workflow_status` — yang berpotensi konflik tentang status mana yang otoritatif.

---

### 3.5 Tabel `kurikulum_komponen_nilaians`

**Migrasi:** `2026_09_03_000004`

| Kolom | Tipe | Nullable | Default |
|---|---|---|---|
| `id` | bigIncrements | ❌ | auto |
| `school_id` | unsignedBigInteger | ❌ | — |
| `kurikulum_id` | unsignedBigInteger | ❌ | — |
| `nama` | string(100) | ❌ | — |
| `kode` | string(30) | ❌ | — |
| `bobot` | decimal(5,2) | ✅ | null |
| `deskripsi` | text | ✅ | null |
| `urutan` | integer | ❌ | 0 |
| `is_aktif` | boolean | ❌ | true |
| timestamps + softDeletes | — | — | — |

**Indexes:** Unique `(school_id, kurikulum_id, kode)`  
**Soft Deletes:** ✅

---

### 3.6 Tabel `kurikulum_jenis_programs`

**Migrasi:** `2026_10_03_000002`

| Kolom | Tipe | Nullable | Default |
|---|---|---|---|
| `id` | bigIncrements | ❌ | auto |
| `school_id` | unsignedBigInteger | ❌ | — |
| `kurikulum_id` | unsignedBigInteger | ❌ | — |
| `jenis_program` | string(50) | ❌ | — |
| `keterangan` | text | ✅ | null |
| timestamps | — | — | — |

**Soft Deletes:** ❌

---

### 3.7 Tabel `kurikulum_strukturs`

**Migrasi:** `2026_10_04_000002`

| Kolom | Tipe | Nullable | Default |
|---|---|---|---|
| `id` | bigIncrements | ❌ | auto |
| `school_id` | unsignedBigInteger | ❌ | — |
| `kurikulum_tahun_ajaran_id` | unsignedBigInteger | ❌ | — |
| `mapel_id` | unsignedBigInteger | ❌ | — |
| `tingkat_kelas` | unsignedTinyInteger | ❌ | — |
| `jam_per_minggu` | unsignedTinyInteger | ❌ | — |
| `is_wajib` | boolean | ❌ | true |
| `kelompok` | string(50) | ✅ | null |
| `urutan` | unsignedSmallInteger | ❌ | 0 |
| timestamps + softDeletes | — | — | — |

**Indexes:** Unique `(kurikulum_tahun_ajaran_id, mapel_id, tingkat_kelas)`  
**Soft Deletes:** ✅

---

### 3.8 Tabel `program_pendidikans`

**Migrasi:** `2026_08_27_000005` (menggantikan `jurusans`)  
**Migrasi lanjutan:** `2026_09_03_000002`, `2026_11_19_000001`, `2026_11_22_000001`, `2026_11_22_000002`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` |
| `nama` | string(100) | ❌ | — | |
| `kode` | string(20) | ❌ | — | |
| `jenjang` | string(20) | ❌ | — | ⚠️ Relaxed dari enum ke string |
| `jenis` | string(30) | ❌ | `'umum'` | ⚠️ Relaxed dari enum ke string |
| `kurikulum_id` | unsignedBigInteger | ✅ | null | FK → `kurikulums.id` |
| `deskripsi` | text | ✅ | null | |
| `is_aktif` | boolean | ❌ | true | |
| `created_by` / `updated_by` | unsignedBigInteger | ✅ | null | Audit |
| timestamps + softDeletes | — | — | — | |

**Indexes:** Unique `(school_id, kode)`  
**Soft Deletes:** ✅

**Evolusi:** Awalnya `jurusans` → diganti `program_pendidikans`. Kolom `jenjang`/`jenis` awalnya enum, direlaksasi ke string biasa (menghilangkan validasi level database).

---

### 3.9 Tabel `mapels` (Mata Pelajaran)

**Migrasi awal:** `2026_08_05_000004`  
**Migrasi lanjutan:** `2026_08_27_000001-000002`, `2026_09_02_000001-000002`, `2026_09_03_000002`, `2026_11_20_000001`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` |
| `ulid` | char(26) | ✅ | null | |
| `nama` | string(100) | ❌ | — | |
| `kode` | string(20) | ❌ | — | Unique per school |
| `kelompok` | string(50) | ✅ | null | Kategori/kelompok mapel |
| `kurikulum_id` | unsignedBigInteger | ✅ | null | FK → `kurikulums.id` |
| `program_pendidikan_id` | unsignedBigInteger | ✅ | null | FK → `program_pendidikans.id` |
| `deskripsi` | text | ✅ | null | |
| `is_pilar` | boolean | ❌ | false | |
| `created_by` / `updated_by` | unsignedBigInteger | ✅ | null | Audit |
| timestamps + softDeletes | — | — | — | |

**Indexes:** Unique `(school_id, kode)` (null-safe)  
**Soft Deletes:** ✅

---

### 3.10 Tabel `kelas`

**Migrasi awal:** `2026_08_05_000004`  
**Migrasi lanjutan:** `2026_08_27_000005`, `2026_10_03_000004`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` |
| `nama_kelas` | string(50) | ❌ | — | |
| `tingkat` | unsignedTinyInteger | ❌ | — | 1-12 |
| `kurikulum_id` | unsignedBigInteger | ✅ | null | FK → `kurikulums.id` |
| `program_pendidikan_id` | unsignedBigInteger | ✅ | null | FK → `program_pendidikans.id` |
| `tahun_ajaran_id` | unsignedBigInteger | ✅ | null | FK → `tahun_ajarans.id` |
| `kapasitas` | unsignedInteger | ❌ | 30 | |
| `deskripsi` | text | ✅ | null | |
| timestamps + softDeletes | — | — | — | |

**Indexes:** Unique `(school_id, nama_kelas, tahun_ajaran_id)`  
**Soft Deletes:** ✅

---

### 3.11 Tabel `rombongan_belajars`

**Migrasi:** `2026_08_05_000005`

| Kolom | Tipe | Nullable | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigIncrements | ❌ | auto | PK |
| `school_id` | unsignedBigInteger | ❌ | — | FK → `schools.id` |
| `kelas_id` | unsignedBigInteger | ❌ | — | FK → `kelas.id` |
| `tahun_ajaran_id` | unsignedBigInteger | ❌ | — | FK → `tahun_ajarans.id` |
| `nama` | string(100) | ❌ | — | |
| `wali_kelas_id` | unsignedBigInteger | ✅ | null | FK → `gurus.id` |
| `kapasitas` | unsignedInteger | ❌ | 30 | |
| timestamps + softDeletes | — | — | — | |

**Indexes:** Unique `(school_id, kelas_id, tahun_ajaran_id, nama)`  
**Soft Deletes:** ✅

---

### 3.12 Tabel Pivot

#### `mapel_kelas`

| Kolom | Tipe | FK |
|---|---|---|
| `id` | bigIncrements | — |
| `school_id` | unsignedBigInteger | `schools.id` |
| `mapel_id` | unsignedBigInteger | `mapels.id` |
| `kelas_id` | unsignedBigInteger | `kelas.id` |
| `jam_per_minggu` | unsignedTinyInteger (default 2) | — |

Unique: `(school_id, mapel_id, kelas_id)`. **Soft Deletes: ❌**

#### `rombel_siswas`

| Kolom | Tipe | FK |
|---|---|---|
| `id` | bigIncrements | — |
| `school_id` | unsignedBigInteger | `schools.id` |
| `rombongan_belajar_id` | unsignedBigInteger | `rombongan_belajars.id` |
| `siswa_id` | unsignedBigInteger | `siswas.id` |

Unique: `(rombongan_belajar_id, siswa_id)`. **Soft Deletes: ❌**

#### `plot_guru_mapels`

| Kolom | Tipe | FK |
|---|---|---|
| `id` | bigIncrements | — |
| `school_id` | unsignedBigInteger | `schools.id` |
| `guru_id` | unsignedBigInteger | `gurus.id` |
| `mapel_id` | unsignedBigInteger | `mapels.id` |
| `kelas_id` | unsignedBigInteger | `kelas.id` |
| `tahun_ajaran_id` | unsignedBigInteger | `tahun_ajarans.id` |
| `jam_per_minggu` | unsignedTinyInteger (default 2) | — |

Unique: `(school_id, guru_id, mapel_id, kelas_id, tahun_ajaran_id)`. **Soft Deletes: ✅**

#### `kurikulum_program_pendidikans` — **DEPRECATED & DROPPED**

Tabel ini sudah dihapus sepenuhnya oleh migrasi `2026_11_22_000002`. Relasi kurikulum↔program pendidikan kini melalui FK `kurikulum_id` langsung di `program_pendidikans`.

---

## 4. Model Eloquent & Relasi

### Ringkasan Model Akademik

| Model | File | Tabel | Soft Deletes | ULID Route Key | school_id |
|---|---|---|---|---|---|
| `TahunAjaran` | [`TahunAjaran.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/TahunAjaran.php) | `tahun_ajarans` | ✅ | ✅ | ✅ |
| `Semester` | [`Semester.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/Semester.php) | `semesters` | ✅ | ✅ | ✅ (nullable) |
| `Kurikulum` | [`Kurikulum.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/Kurikulum.php) | `kurikulums` | ✅ | ✅ | ✅ |
| `KurikulumTahunAjaran` | [`KurikulumTahunAjaran.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/KurikulumTahunAjaran.php) | `kurikulum_tahun_ajarans` | ❌ | ✅ | ✅ |
| `KurikulumKomponenNilai` | [`KurikulumKomponenNilai.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/KurikulumKomponenNilai.php) | `kurikulum_komponen_nilaians` | ✅ | ❌ | ✅ |
| `KurikulumJenisProgram` | [`KurikulumJenisProgram.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/KurikulumJenisProgram.php) | `kurikulum_jenis_programs` | ❌ | ❌ | ✅ |
| `KurikulumStruktur` | [`KurikulumStruktur.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/KurikulumStruktur.php) | `kurikulum_strukturs` | ✅ | ❌ | ✅ |
| `ProgramPendidikan` | [`ProgramPendidikan.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/ProgramPendidikan.php) | `program_pendidikans` | ✅ | ❌ (ID) | ✅ |
| `Mapel` | [`Mapel.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/Mapel.php) | `mapels` | ✅ | ✅ | ✅ |
| `Kelas` | [`Kelas.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/Kelas.php) | `kelas` | ✅ | ❌ (ID) | ✅ |
| `RombonganBelajar` | [`RombonganBelajar.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/RombonganBelajar.php) | `rombongan_belajars` | ✅ | ❌ (ID) | ✅ |
| `MapelKelas` | [`MapelKelas.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/MapelKelas.php) | `mapel_kelas` | ❌ | ❌ | ✅ |
| `PlotGuruMapel` | [`PlotGuruMapel.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/PlotGuruMapel.php) | `plot_guru_mapels` | ✅ | ❌ | ✅ |

### Peta Relasi Model

```
TahunAjaran
  ├─ belongsTo → School
  ├─ hasMany → Semester
  ├─ hasMany → Kelas
  ├─ hasMany → RombonganBelajar
  ├─ hasMany → PlotGuruMapel
  ├─ hasMany → KurikulumTahunAjaran
  ├─ belongsToMany → Kurikulum (through kurikulum_tahun_ajarans)
  ├─ belongsTo → User (createdBy, updatedBy, arsipOleh, workflowUpdatedBy)

Kurikulum
  ├─ belongsTo → School
  ├─ hasMany → KurikulumKomponenNilai
  ├─ hasMany → KurikulumTahunAjaran
  ├─ hasMany → KurikulumJenisProgram
  ├─ hasMany → ProgramPendidikan
  ├─ hasMany → Kelas
  ├─ hasMany → Mapel
  ├─ belongsToMany → TahunAjaran (through kurikulum_tahun_ajarans)

KurikulumTahunAjaran
  ├─ belongsTo → School, Kurikulum, TahunAjaran, User
  ├─ hasMany → KurikulumStruktur

ProgramPendidikan
  ├─ belongsTo → School, Kurikulum, User
  ├─ hasMany → Kelas, Mapel

Mapel
  ├─ belongsTo → School, Kurikulum, ProgramPendidikan, User
  ├─ belongsToMany → Kelas (through mapel_kelas) [method: kelasRelation()]
  ├─ hasMany → PlotGuruMapel, KurikulumStruktur, JadwalPelajaran

Kelas
  ├─ belongsTo → School, Kurikulum, ProgramPendidikan, TahunAjaran
  ├─ hasMany → RombonganBelajar, PlotGuruMapel, JadwalPelajaran
  ├─ belongsToMany → Mapel (through mapel_kelas)

RombonganBelajar
  ├─ belongsTo → School, Kelas, TahunAjaran
  ├─ belongsTo → Guru (waliKelas)
  ├─ belongsToMany → Siswa (through rombel_siswas)
```

### Boot Methods (Auto-generate)

| Model | Boot Action |
|---|---|
| TahunAjaran | Auto-generate ULID + slug pada `creating` |
| Semester | Auto-generate ULID pada `creating` |
| Kurikulum | Auto-generate ULID pada `creating` |
| KurikulumTahunAjaran | Auto-generate ULID pada `creating` |
| Mapel | Auto-generate ULID pada `creating` |

### Inkonsistensi Route Key Name

| Model | `getRouteKeyName()` | Keterangan |
|---|---|---|
| TahunAjaran | `'ulid'` | Routing via ULID |
| Semester | `'ulid'` | ⚠️ Tapi beberapa route menggunakan numeric ID |
| Kurikulum | `'ulid'` | Routing via ULID |
| KurikulumTahunAjaran | `'ulid'` | Routing via ULID |
| Mapel | `'ulid'` | Routing via ULID |
| Kelas | default (`'id'`) | Routing via numeric ID |
| RombonganBelajar | default (`'id'`) | Routing via numeric ID |
| ProgramPendidikan | default (`'id'`) | Routing via numeric ID |

**⚠️ Campuran ULID dan ID berpotensi membingungkan dan menyulitkan konsistensi API.**

---

## 5. Modul Tahun Ajaran

### 5.1 Backend

**Controller:** [`MasterDataTahunAjaranController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/MasterDataTahunAjaranController.php)

| Method | HTTP | Endpoint | Permission | Deskripsi |
|---|---|---|---|---|
| `index` | GET | `/api/tahun-ajaran` | `tahun_ajaran.view` | List + filter + pagination |
| `store` | POST | `/api/tahun-ajaran` | `tahun_ajaran.create` | Buat TA baru |
| `show` | GET | `/api/tahun-ajaran/{ulid}` | `tahun_ajaran.view` | Detail TA + semesters + counts |
| `update` | PUT | `/api/tahun-ajaran/{ulid}` | `tahun_ajaran.update` | Edit TA |
| `destroy` | DELETE | `/api/tahun-ajaran/{ulid}` | `tahun_ajaran.delete` | Soft delete |
| `restore` | POST | `/api/tahun-ajaran/{ulid}/restore` | `tahun_ajaran.delete` | Restore |
| `forceDelete` | DELETE | `/api/tahun-ajaran/{ulid}/force` | `tahun_ajaran.delete` | Permanent delete |
| `setAktif` | POST | `/api/tahun-ajaran/{ulid}/set-aktif` | `tahun_ajaran.manage` | Set TA aktif |
| `arsipkan` | POST | `/api/tahun-ajaran/{ulid}/arsipkan` | `tahun_ajaran.manage` | Arsipkan |
| `batalArsip` | POST | `/api/tahun-ajaran/{ulid}/batal-arsip` | `tahun_ajaran.manage` | Batal arsip |
| `recycleBin` | GET | `/api/tahun-ajaran/recycle-bin` | `tahun_ajaran.view` | List soft-deleted |
| `arsip` | GET | `/api/tahun-ajaran/arsip` | `tahun_ajaran.view` | List yang diarsipkan |
| `kesiapanChecklist` | GET | `/api/tahun-ajaran/{ulid}/kesiapan` | `tahun_ajaran.view` | Checklist kesiapan |
| `statistikAkademik` | GET | `/api/tahun-ajaran/{ulid}/statistik` | `tahun_ajaran.view` | Statistik akademik |
| `getSemesters` | GET | `/api/tahun-ajaran/{ulid}/semesters` | `tahun_ajaran.view` | List semester |
| `storeSemester` | POST | `/api/tahun-ajaran/{ulid}/semesters` | `tahun_ajaran.manage` | Buat semester |
| `updateSemester` | PUT | `/api/semesters/{id}` | `tahun_ajaran.manage` | Edit semester |
| `deleteSemester` | DELETE | `/api/semesters/{id}` | `tahun_ajaran.delete` | Hapus semester |
| `setAktifSemester` | POST | `/api/semesters/{id}/set-aktif` | `tahun_ajaran.manage` | Set semester aktif |

**Validasi:** Inline — tidak menggunakan FormRequest.  
**Service Layer:** Tidak ada — business logic langsung di controller.

### 5.2 Frontend

**Hook:** [`useTahunAjaran.js`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks/useTahunAjaran.js)

**Halaman per Role:**

| Role | Halaman | File | CRUD |
|---|---|---|---|
| **Operator** | List + Detail + Arsip + RecycleBin + Semester | Shared components | Full CRUD + manage |
| **Wakasek** | List + Detail + Arsip + Semester | Shared components | View + limited edit |
| **Kepsek** | List (read-only) | [`TahunAjaranKepsek.jsx`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/pages/kepsek/TahunAjaranKepsek.jsx) | View only |
| Guru | ❌ | — | Tidak ada |
| Siswa | ❌ | — | Tidak ada |
| Orang Tua | ❌ | — | Tidak ada |

**Shared Components:** [`frontend/src/shared/tahun-ajaran/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/shared/tahun-ajaran/)
- `TahunAjaranSemester.jsx` — List utama dengan tab (Aktif, Semua, Arsip)
- `DetailTahunAjaran.jsx` — Detail + semester + statistik
- `DetailSemester.jsx` — Detail semester
- `components/ModalTahunAjaran.jsx` — Modal create/edit
- `components/ModalBuatSemester.jsx` — Modal buat semester
- `components/RecycleBinTahunAjaran.jsx` — Recycle bin
- `components/ModalChecklistKesiapan.jsx` — Checklist kesiapan

**Permission check di frontend:**
```jsx
const canCreate = userPermissions?.includes('tahun_ajaran.create');
const canEdit = userPermissions?.includes('tahun_ajaran.update');
const canDelete = userPermissions?.includes('tahun_ajaran.delete');
```

### 5.3 Status: ✅ **Berjalan Penuh**

---

## 6. Modul Kurikulum

### 6.1 Backend

**Controllers:**
- [`KurikulumController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/KurikulumController.php) — Master CRUD + implementasi
- [`KurikulumCakupanController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/KurikulumCakupanController.php) — Cakupan (program pendidikan linkage)
- [`KurikulumStrukturController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/KurikulumStrukturController.php) — Struktur mapel per implementasi
- [`KurikulumWorkflowController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/KurikulumWorkflowController.php) — State machine workflow

**Workflow State Machine:**
```
draft → diajukan → disetujui → aktif → nonaktif
                 → revisi → diajukan (kembali)
         ↑               aktif → nonaktif → aktif
```

| Transition | Dari | Ke |
|---|---|---|
| Ajukan | `draft` | `diajukan` |
| Setujui | `diajukan` | `disetujui` |
| Revisi | `diajukan` | `revisi` |
| Aktifkan | `disetujui` | `aktif` |
| Nonaktifkan | `aktif` | `nonaktif` |
| Reaktifkan | `nonaktif` | `aktif` |
| Ajukan Ulang | `revisi` | `diajukan` |

### 6.2 Frontend

**Hook:** [`useKurikulum.js`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks/useKurikulum.js)

**Shared Components:** [`frontend/src/shared/kurikulum/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/shared/kurikulum/)
- `DaftarImplementasiKurikulum.jsx` — List implementasi per tahun ajaran
- `DetailImplementasiKurikulum.jsx` — Detail + workflow + struktur
- `components/ImplementasiStatusBadge.jsx` — Badge status
- `components/ImplementasiWorkflowPanel.jsx` — Panel transisi workflow
- `components/StrukturKurikulumSection.jsx` — Section struktur mapel

**Halaman per Role:**

| Role | Akses | Kemampuan |
|---|---|---|
| **Operator** | List + Detail | Manage implementasi, CRUD struktur |
| **Wakasek** | List + Detail | Manage + workflow transition |
| **Kepsek** | List + Detail | View + workflow approve/transition |
| Lainnya | ❌ | Tidak ada |

### 6.3 Status: ✅ **Berjalan Penuh** (termasuk workflow)

---

## 7. Modul Program Pendidikan

### 7.1 Backend

**Controller:** [`MasterDataProgramPendidikanController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/MasterDataProgramPendidikanController.php)

| Method | HTTP | Endpoint | Permission |
|---|---|---|---|
| `index` | GET | `/api/program-pendidikan` | `program_pendidikan.view` |
| `store` | POST | `/api/program-pendidikan` | `program_pendidikan.create` |
| `show` | GET | `/api/program-pendidikan/{id}` | `program_pendidikan.view` |
| `update` | PUT | `/api/program-pendidikan/{id}` | `program_pendidikan.update` |
| `destroy` | DELETE | `/api/program-pendidikan/{id}` | `program_pendidikan.delete` |
| `toggleStatus` | PUT | `/api/program-pendidikan/{id}/toggle-status` | `program_pendidikan.update` |
| `restore` | POST | `/api/program-pendidikan/{id}/restore` | `program_pendidikan.delete` |
| `forceDelete` | DELETE | `/api/program-pendidikan/{id}/force` | `program_pendidikan.delete` |
| `recycleBin` | GET | `/api/program-pendidikan/recycle-bin` | `program_pendidikan.view` |

### 7.2 Frontend

**Hook:** [`useProgramPendidikan.js`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks/useProgramPendidikan.js)

| Role | Halaman | CRUD |
|---|---|---|
| **Operator** | `MasterProgramPendidikan.jsx` + `RecycleBinProgram.jsx` | Full CRUD |
| **Wakasek** | `MasterProgramWakasek.jsx` + `RecycleBinProgramWakasek.jsx` | View + Create + Update (no delete) |
| Lainnya | ❌ | Tidak ada |

**⚠️ Duplikasi:** Operator dan Wakasek memiliki halaman terpisah yang serupa — tidak menggunakan pola shared component seperti Tahun Ajaran.

### 7.3 Status: ✅ **Berjalan Penuh**

---

## 8. Modul Mata Pelajaran

### 8.1 Backend

**Controller:** [`MasterDataMapelController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/MasterDataMapelController.php)

| Method | HTTP | Endpoint | Permission | Keterangan |
|---|---|---|---|---|
| `index` | GET | `/api/mapel` | `mapel.view` | Filter: kelompok, kurikulum, program, kelas |
| `store` | POST | `/api/mapel` | `mapel.create` | |
| `show` | GET | `/api/mapel/{ulid}` | `mapel.view` | |
| `update` | PUT | `/api/mapel/{ulid}` | `mapel.update` | |
| `destroy` | DELETE | `/api/mapel/{ulid}` | `mapel.delete` | |
| `restore` | POST | `/api/mapel/{ulid}/restore` | `mapel.delete` | |
| `forceDelete` | DELETE | `/api/mapel/{ulid}/force` | `mapel.delete` | |
| `recycleBin` | GET | `/api/mapel/recycle-bin` | `mapel.view` | |
| `import` | POST | `/api/mapel/import` | `mapel.create` | Import Excel |
| `downloadTemplate` | GET | `/api/mapel/import/template` | `mapel.view` | Download template |

### 8.2 Frontend

**Hook:** [`useMapel.js`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks/useMapel.js)

| Role | Halaman | CRUD |
|---|---|---|
| **Operator** | `MasterMapel.jsx`, `TambahEditMapel.jsx` | Full CRUD + import |
| **Wakasek** | `MasterMapelWakasek.jsx`, `TambahEditMapel.jsx` (shared) | View + Create + Update (no delete) |
| Lainnya | ❌ | Tidak ada |

**Fitur Import:** Excel import tersedia dengan template download. Kolom: nama, kode, kelompok, kurikulum_kode, program_pendidikan_kode.

### 8.3 Status: ✅ **Berjalan Penuh**

---

## 9. Modul Kelas

### 9.1 Backend

**Controller:** [`MasterDataKelasController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/MasterDataKelasController.php)

| Method | HTTP | Endpoint | Permission |
|---|---|---|---|
| `index` | GET | `/api/kelas` | `kelas.view` |
| `store` | POST | `/api/kelas` | `kelas.create` |
| `show` | GET | `/api/kelas/{id}` | `kelas.view` |
| `update` | PUT | `/api/kelas/{id}` | `kelas.update` |
| `destroy` | DELETE | `/api/kelas/{id}` | `kelas.delete` |
| `restore` | POST | `/api/kelas/{id}/restore` | `kelas.delete` |
| `forceDelete` | DELETE | `/api/kelas/{id}/force` | `kelas.delete` |
| `recycleBin` | GET | `/api/kelas/recycle-bin` | `kelas.view` |

### 9.2 Frontend

**Hook:** [`useKelas.js`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks/useKelas.js)

| Role | Halaman | CRUD |
|---|---|---|
| **Operator** | `MasterKelas.jsx`, `DetailKelas.jsx`, `RecycleBinKelas.jsx` | Full CRUD |
| **Wakasek** | `MasterKelasWakasek.jsx`, `DetailKelasWakasek.jsx` | View only |
| Lainnya | ❌ | Tidak ada |

### 9.3 Status: ✅ **Berjalan Penuh**

---

## 10. Modul Rombongan Belajar (Rombel)

### 10.1 Backend

**Controller:** [`MasterDataRombelController.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/MasterDataRombelController.php)

| Method | HTTP | Endpoint | Permission |
|---|---|---|---|
| `index` | GET | `/api/rombel` | `rombel.view` |
| `store` | POST | `/api/rombel` | `rombel.create` |
| `show` | GET | `/api/rombel/{id}` | `rombel.view` |
| `update` | PUT | `/api/rombel/{id}` | `rombel.update` |
| `destroy` | DELETE | `/api/rombel/{id}` | `rombel.delete` |
| `restore` | POST | `/api/rombel/{id}/restore` | `rombel.delete` |
| `forceDelete` | DELETE | `/api/rombel/{id}/force` | `rombel.delete` |
| `recycleBin` | GET | `/api/rombel/recycle-bin` | `rombel.view` |
| `getSiswa` | GET | `/api/rombel/{id}/siswa` | `rombel.view` |
| `addSiswa` | POST | `/api/rombel/{id}/siswa` | `rombel.manage` |
| `removeSiswa` | DELETE | `/api/rombel/{id}/siswa/{siswa}` | `rombel.manage` |

### 10.2 Frontend

**Hook:** [`useRombel.js`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/hooks/useRombel.js)

| Role | Halaman | CRUD |
|---|---|---|
| **Operator** | `DataRombel.jsx`, `TambahEditRombel.jsx`, `DetailRombel.jsx`, `RecycleBinRombel.jsx` | Full CRUD + manage siswa |
| Wakasek | ❌ | Tidak ada halaman |
| Kepsek | ❌ | Tidak ada halaman |
| Lainnya | ❌ | Tidak ada |

**⚠️ Hanya Operator** yang memiliki akses ke Rombel. Tidak ada role lain yang bisa melihat data rombel melalui modul akademik.

### 10.3 Status: ✅ **Berjalan** (Operator-only)

---

## 11. Alur Proses Akademik

### Alur Lengkap dari Tahun Ajaran sampai Rombel

```mermaid
flowchart TD
    A["1. Buat Tahun Ajaran"] --> B["2. Buat Semester<br/>(Ganjil / Genap)"]
    A --> C["3. Implementasi Kurikulum<br/>(kurikulum_tahun_ajarans)"]
    C --> D["4. Workflow: draft → diajukan → disetujui → aktif"]
    C --> E["5. Atur Struktur Kurikulum<br/>(mapel + tingkat + jam)"]
    A --> F["6. Buat Kelas<br/>(terkait TA + kurikulum + program)"]
    F --> G["7. Assign Mapel ke Kelas<br/>(mapel_kelas)"]
    F --> H["8. Buat Rombel<br/>(terkait kelas + TA)"]
    H --> I["9. Assign Wali Kelas<br/>(guru)"]
    H --> J["10. Assign Siswa ke Rombel<br/>(rombel_siswas)"]
    F --> K["11. Plot Guru Mapel<br/>(guru + mapel + kelas + TA)"]
    B --> L["12. Set Semester Aktif"]
    A --> M["13. Set Tahun Ajaran Aktif"]
    M --> N["14. Arsipkan TA yang Selesai"]
```

### Data Flow: Frontend → Backend → Database

```
1. User klik "Tambah Tahun Ajaran" di UI
2. Frontend modal: input nama, tanggal mulai/selesai, deskripsi
3. Hook useTahunAjaran.createTahunAjaran() dipanggil
4. Axios POST /api/tahun-ajaran + Bearer token
5. Middleware: auth:sanctum → check.school → permission:tahun_ajaran.create
6. Controller store(): inline validate → create model (auto ULID + slug)
7. Database: INSERT INTO tahun_ajarans
8. Response JSON → frontend update state
```

---

## 12. Sistem RBAC & Seluruh Role

### 12.1 Daftar Lengkap Role

| # | Role Slug | Deskripsi | Level | Bidang |
|---|---|---|---|---|
| 1 | `super_admin` | Administrator platform | Platform | — |
| 2 | `operator` | Operator sekolah (data entry utama) | Sekolah | — |
| 3 | `kepsek` | Kepala Sekolah | Sekolah | — |
| 4 | `wakasek` | Wakil Kepala Sekolah | Sekolah | kurikulum, kesiswaan, sarana_prasarana, humas |
| 5 | `guru` | Guru | Sekolah | — |
| 6 | `wali_kelas` | Wali Kelas | Sekolah | — |
| 7 | `guru_bk` | Guru Bimbingan Konseling | Sekolah | — |
| 8 | `siswa` | Siswa | Sekolah | — |
| 9 | `orang_tua` | Orang Tua/Wali | Sekolah | — |
| 10 | `bendahara` | Bendahara | Sekolah | — |
| 11 | `tata_usaha` | Tata Usaha | Sekolah | — |
| 12 | `pustakawan` | Pustakawan | Sekolah | — |
| 13 | `admin_ppdb` | Admin PPDB | Sekolah | — |
| 14 | `admin_keuangan` | Admin Keuangan | Sekolah | — |

### 12.2 Arsitektur RBAC

**Tabel:**
- `roles` — Daftar master role
- `permissions` — Daftar master permission (format: `{module}.{action}`)
- `role_permissions` — Pivot role ↔ permission (scoped by school_id)
- `user_roles` — Pivot user ↔ role (dengan `bidang` dan `school_id`)

**Middleware Stack (urutan eksekusi per request API akademik):**

```
1. auth:sanctum        → Verifikasi token Sanctum
2. check.school        → Pastikan user punya school_id (super_admin exempt)
3. permission:xxx.yyy  → Cek permission spesifik (super_admin bypass ALL)
```

**File middleware:**
- [`CheckSchool.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Middleware/CheckSchool.php)
- [`CheckPermission.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Middleware/CheckPermission.php)

**SyncPermissions Command:** [`SyncPermissions.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Console/Commands/SyncPermissions.php) — Sumber otoritatif assignment permission ke role.

### 12.3 Frontend Authorization

**ProtectedRoute** ([`ProtectedRoute.jsx`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/routes/ProtectedRoute.jsx)):
- Hanya cek **role** (bukan permission) — `allowedRoles.includes(user.role)`
- Jika role tidak sesuai → redirect ke `/unauthorized`

**Dalam komponen:**
- Shared components menggunakan `userPermissions?.includes('xxx.yyy')` untuk show/hide tombol CRUD
- Permission names sama antara frontend dan backend

**AuthContext** ([`AuthContext.jsx`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/frontend/src/contexts/AuthContext.jsx)):
- Login → `POST /api/auth/login` → token + user data
- Me → `GET /api/auth/me` → user + role + permissions array
- Menyediakan: `user`, `userPermissions`, `loading`, `login()`, `logout()`

### 12.4 Akses Per Role ke Halaman Frontend

| Role | Sidebar Akademik | Halaman yang Tersedia |
|---|---|---|
| **super_admin** | ❌ (hanya platform mgmt) | Manage schools, plans, subscriptions |
| **operator** | ✅ Full menu | TA, Kurikulum, Program, Mapel, Kelas, Jadwal, Rombel |
| **wakasek** | ✅ Partial menu | TA, Kurikulum, Program, Mapel, Kelas |
| **kepsek** | ✅ Minimal menu | TA (view), Kurikulum (view + approve) |
| **guru** | ❌ | Dashboard, Profil, Data Siswa, Jadwal, LMS, Absensi |
| **wali_kelas** | ❌ | Dashboard, Rapor, siswa di rombel-nya |
| **guru_bk** | ❌ | Catatan BK, Konseling |
| **siswa** | ❌ | Dashboard, Data Diri, Jadwal, LMS, Rapor, Absensi |
| **orang_tua** | ❌ | Dashboard, Data Anak, Rapor, Pembayaran |
| **bendahara** | ❌ | Dashboard Keuangan, Tagihan, Pembayaran |
| **tata_usaha** | ❌ | Dashboard TU |
| **pustakawan** | ❌ | Dashboard Perpustakaan |
| **admin_ppdb** | ❌ | Dashboard PPDB, Calon Siswa |
| **admin_keuangan** | ❌ | Dashboard Admin Keuangan |

---

## 13. Matriks Akses Seluruh Role

### Terhadap Modul Akademik (Backend Permission)

| Modul | Aksi | super_admin | operator | wakasek | kepsek | guru | wali_kelas | guru_bk | siswa | orang_tua | bendahara | tata_usaha | pustakawan | admin_ppdb | admin_keuangan |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| **Tahun Ajaran** | View | ✅¹ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Create | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Update | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Delete | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Manage | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Kurikulum** | View | ✅¹ | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Create | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Update | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Delete | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Manage | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Workflow | ✅¹ | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Program Pend.** | View | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Create | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Update | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Delete | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Mapel** | View | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Create | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Update | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Delete | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Kelas** | View | ✅¹ | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Create | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Update | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Delete | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Rombel** | View | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Create | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Update | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Delete | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| | Manage | ✅¹ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |

> ¹ super_admin bypass melalui middleware, bukan assignment permission eksplisit

---

## 14. Daftar API Endpoint

### Tahun Ajaran — 19 endpoint

| # | Method | Endpoint | Permission |
|---|---|---|---|
| 1 | GET | `/api/tahun-ajaran` | `tahun_ajaran.view` |
| 2 | POST | `/api/tahun-ajaran` | `tahun_ajaran.create` |
| 3 | GET | `/api/tahun-ajaran/recycle-bin` | `tahun_ajaran.view` |
| 4 | GET | `/api/tahun-ajaran/arsip` | `tahun_ajaran.view` |
| 5 | GET | `/api/tahun-ajaran/{tahunAjaran}` | `tahun_ajaran.view` |
| 6 | PUT | `/api/tahun-ajaran/{tahunAjaran}` | `tahun_ajaran.update` |
| 7 | DELETE | `/api/tahun-ajaran/{tahunAjaran}` | `tahun_ajaran.delete` |
| 8 | POST | `/api/tahun-ajaran/{tahunAjaran}/restore` | `tahun_ajaran.delete` |
| 9 | DELETE | `/api/tahun-ajaran/{tahunAjaran}/force` | `tahun_ajaran.delete` |
| 10 | POST | `/api/tahun-ajaran/{tahunAjaran}/set-aktif` | `tahun_ajaran.manage` |
| 11 | POST | `/api/tahun-ajaran/{tahunAjaran}/arsipkan` | `tahun_ajaran.manage` |
| 12 | POST | `/api/tahun-ajaran/{tahunAjaran}/batal-arsip` | `tahun_ajaran.manage` |
| 13 | GET | `/api/tahun-ajaran/{tahunAjaran}/kesiapan` | `tahun_ajaran.view` |
| 14 | GET | `/api/tahun-ajaran/{tahunAjaran}/statistik` | `tahun_ajaran.view` |
| 15 | GET | `/api/tahun-ajaran/{tahunAjaran}/semesters` | `tahun_ajaran.view` |
| 16 | POST | `/api/tahun-ajaran/{tahunAjaran}/semesters` | `tahun_ajaran.manage` |
| 17 | PUT | `/api/semesters/{semester}` | `tahun_ajaran.manage` |
| 18 | DELETE | `/api/semesters/{semester}` | `tahun_ajaran.delete` |
| 19 | POST | `/api/semesters/{semester}/set-aktif` | `tahun_ajaran.manage` |

### Kurikulum — 15 endpoint

| # | Method | Endpoint | Permission |
|---|---|---|---|
| 1 | GET | `/api/kurikulum` | `kurikulum.view` |
| 2 | POST | `/api/kurikulum` | `kurikulum.create` |
| 3 | GET | `/api/kurikulum/{kurikulum}` | `kurikulum.view` |
| 4 | PUT | `/api/kurikulum/{kurikulum}` | `kurikulum.update` |
| 5 | DELETE | `/api/kurikulum/{kurikulum}` | `kurikulum.delete` |
| 6 | GET | `/api/kurikulum/{kurikulum}/cakupan` | `kurikulum.view` |
| 7 | PUT | `/api/kurikulum/{kurikulum}/cakupan` | `kurikulum.manage` |
| 8 | GET | `/api/kurikulum-implementasi` | `kurikulum.view` |
| 9 | GET | `/api/kurikulum-implementasi/{id}` | `kurikulum.view` |
| 10 | PUT | `/api/kurikulum-implementasi/{id}/status` | `kurikulum.manage` |
| 11 | GET | `/api/kurikulum-implementasi/{id}/struktur` | `kurikulum.view` |
| 12 | POST | `/api/kurikulum-implementasi/{id}/struktur` | `kurikulum.manage` |
| 13 | PUT | `/api/kurikulum-struktur/{id}` | `kurikulum.manage` |
| 14 | DELETE | `/api/kurikulum-struktur/{id}` | `kurikulum.manage` |
| 15 | GET | `/api/kurikulum-implementasi/{id}/workflow` | `kurikulum.view` |
| 16 | POST | `/api/kurikulum-implementasi/{id}/workflow/transition` | `kurikulum_implementasi.workflow_transition` |

### Program Pendidikan — 9 endpoint

| # | Method | Endpoint | Permission |
|---|---|---|---|
| 1 | GET | `/api/program-pendidikan` | `program_pendidikan.view` |
| 2 | POST | `/api/program-pendidikan` | `program_pendidikan.create` |
| 3 | GET | `/api/program-pendidikan/recycle-bin` | `program_pendidikan.view` |
| 4 | GET | `/api/program-pendidikan/{id}` | `program_pendidikan.view` |
| 5 | PUT | `/api/program-pendidikan/{id}` | `program_pendidikan.update` |
| 6 | DELETE | `/api/program-pendidikan/{id}` | `program_pendidikan.delete` |
| 7 | PUT | `/api/program-pendidikan/{id}/toggle-status` | `program_pendidikan.update` |
| 8 | POST | `/api/program-pendidikan/{id}/restore` | `program_pendidikan.delete` |
| 9 | DELETE | `/api/program-pendidikan/{id}/force` | `program_pendidikan.delete` |

### Mapel — 10 endpoint

| # | Method | Endpoint | Permission |
|---|---|---|---|
| 1 | GET | `/api/mapel` | `mapel.view` |
| 2 | POST | `/api/mapel` | `mapel.create` |
| 3 | GET | `/api/mapel/recycle-bin` | `mapel.view` |
| 4 | POST | `/api/mapel/import` | `mapel.create` |
| 5 | GET | `/api/mapel/import/template` | `mapel.view` |
| 6 | GET | `/api/mapel/{mapel}` | `mapel.view` |
| 7 | PUT | `/api/mapel/{mapel}` | `mapel.update` |
| 8 | DELETE | `/api/mapel/{mapel}` | `mapel.delete` |
| 9 | POST | `/api/mapel/{mapel}/restore` | `mapel.delete` |
| 10 | DELETE | `/api/mapel/{mapel}/force` | `mapel.delete` |

### Kelas — 8 endpoint

| # | Method | Endpoint | Permission |
|---|---|---|---|
| 1 | GET | `/api/kelas` | `kelas.view` |
| 2 | POST | `/api/kelas` | `kelas.create` |
| 3 | GET | `/api/kelas/recycle-bin` | `kelas.view` |
| 4 | GET | `/api/kelas/{kelas}` | `kelas.view` |
| 5 | PUT | `/api/kelas/{kelas}` | `kelas.update` |
| 6 | DELETE | `/api/kelas/{kelas}` | `kelas.delete` |
| 7 | POST | `/api/kelas/{kelas}/restore` | `kelas.delete` |
| 8 | DELETE | `/api/kelas/{kelas}/force` | `kelas.delete` |

### Rombel — 11 endpoint

| # | Method | Endpoint | Permission |
|---|---|---|---|
| 1 | GET | `/api/rombel` | `rombel.view` |
| 2 | POST | `/api/rombel` | `rombel.create` |
| 3 | GET | `/api/rombel/recycle-bin` | `rombel.view` |
| 4 | GET | `/api/rombel/{rombel}` | `rombel.view` |
| 5 | PUT | `/api/rombel/{rombel}` | `rombel.update` |
| 6 | DELETE | `/api/rombel/{rombel}` | `rombel.delete` |
| 7 | POST | `/api/rombel/{rombel}/restore` | `rombel.delete` |
| 8 | DELETE | `/api/rombel/{rombel}/force` | `rombel.delete` |
| 9 | GET | `/api/rombel/{rombel}/siswa` | `rombel.view` |
| 10 | POST | `/api/rombel/{rombel}/siswa` | `rombel.manage` |
| 11 | DELETE | `/api/rombel/{rombel}/siswa/{siswa}` | `rombel.manage` |

**Total: 72 endpoint akademik**

---

## 15. Temuan Masalah & Inkonsistensi

### 🔴 Masalah Kritis (High)

#### H1. Tidak Ada Global Scope untuk Multi-Tenant Isolation

**Lokasi:** Semua model di [`backend/app/Models/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Models/)  
**Deskripsi:** Isolasi multi-tenant dilakukan manual per-query (`where('school_id', ...)`) di setiap controller. Tidak ada `GlobalScope` otomatis pada model.  
**Risiko:** Jika developer lupa menambahkan filter `school_id` pada query baru, data dari sekolah lain bisa bocor (cross-tenant leakage).  
**Status:** Belum diperbaiki

#### H2. Dual Status pada `kurikulum_tahun_ajarans`

**Lokasi:** Tabel `kurikulum_tahun_ajarans` — kolom `status_implementasi` dan `workflow_status`  
**Deskripsi:** Dua kolom status yang bisa saling konflik. `status_implementasi` berasal dari enum `StatusImplementasiKurikulum`, sementara `workflow_status` ditambahkan belakangan dengan lifecycle-nya sendiri.  
**Risiko:** State yang tidak sinkron — satu bisa `aktif` sementara yang lain masih `draft`.  
**Status:** Desain bermasalah — perlu klarifikasi mana yang otoritatif

#### H3. Bidang Wakasek Tidak Ditegakkan (Not Enforced)

**Lokasi:** Kolom `bidang` di tabel `user_roles` (dari migrasi `2026_09_07_000001`)  
**Deskripsi:** Field `bidang` (kurikulum, kesiswaan, sarana_prasarana, humas) ada di database dan dikembalikan oleh API, tapi **tidak pernah dicek** di middleware, controller, atau frontend.  
**Risiko:** Wakasek bidang kesiswaan bisa mengakses semua fitur kurikulum. Saat ini semua wakasek memiliki akses identik.  
**Status:** Data model ada tapi enforcement belum diimplementasikan

---

### 🟡 Masalah Sedang (Medium)

#### M1. Nullable `school_id` pada `semesters`

**Lokasi:** Tabel `semesters`, migrasi `2026_08_21_000011`  
**Deskripsi:** `school_id` ditambahkan belakangan sebagai nullable. Record yang dibuat sebelum migrasi bisa memiliki `school_id = NULL`.  
**Risiko:** Query yang filter berdasarkan school_id akan melewatkan record-record tersebut.

#### M2. Permission yang Didefinisikan tapi Tidak Digunakan

**Lokasi:** [`SyncPermissions.php`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Console/Commands/SyncPermissions.php)  
**Deskripsi:** Permission berikut terdaftar tapi tidak pernah dicek di route/controller:
- `tahun_ajaran.set_aktif` — route menggunakan `tahun_ajaran.manage`
- `tahun_ajaran.arsip` — route menggunakan `tahun_ajaran.manage`

**Risiko:** Membingungkan developer, memberikan ilusi fine-grained access yang tidak ada.

#### M3. Inkonsistensi Route Key (ULID vs ID)

**Lokasi:** Berbagai model dan routes  
**Deskripsi:**
| Identifier | Model |
|---|---|
| ULID | TahunAjaran, Kurikulum, Mapel, KurikulumTahunAjaran, Semester |
| Numeric ID | Kelas, RombonganBelajar, ProgramPendidikan |

**Risiko:** Frontend hooks menggunakan `{id}` generik — bisa mismatch dengan backend yang expect ULID.

#### M4. Tidak Ada FormRequest Validation

**Lokasi:** Semua controller di [`MasterData/`](file:///Users/sahalanwarhadi/project_Sahal/Scholara/backend/app/Http/Controllers/MasterData/)  
**Deskripsi:** Semua validasi dilakukan inline (`$request->validate([...])`) tanpa FormRequest class.  
**Risiko:** Tidak reusable, sulit ditest terpisah, tidak ada authorization di layer validasi.

#### M5. Tidak Ada Service Layer

**Lokasi:** Backend — tidak ada direktori `app/Services/` untuk modul akademik  
**Deskripsi:** Semua business logic di controller. Fat controllers.  
**Risiko:** Duplikasi logic, kesulitan testing, maintainability rendah.

#### M6. Validasi Enum Dihilangkan pada `program_pendidikans`

**Lokasi:** Migrasi `2026_11_22_000001_relax_program_pendidikans_enums.php`  
**Deskripsi:** Kolom `jenjang` dan `jenis` diubah dari enum ke string biasa, menghilangkan validasi level database.  
**Risiko:** Nilai arbitrary bisa masuk tanpa validasi jika application-level validation terlewat.

#### M7. Overlap `mapel_kelas` vs `kurikulum_strukturs`

**Lokasi:** Tabel `mapel_kelas` dan `kurikulum_strukturs`  
**Deskripsi:** Keduanya menghubungkan mapel ke tingkat kelas:
- `mapel_kelas` — mapel ↔ kelas instance
- `kurikulum_strukturs` — mapel ↔ kurikulum implementation + tingkat

**Risiko:** Data bisa divergen — mapel ada di struktur kurikulum tapi tidak di mapel_kelas, atau sebaliknya. Tidak ada mekanisme sinkronisasi.

---

### 🟢 Masalah Ringan (Low)

#### L1. Duplikasi Halaman Frontend (Operator vs Wakasek)

**Lokasi:** `pages/operator/akademik/` dan `pages/wakasek/akademik/`  
**Deskripsi:** Mapel, Program Pendidikan, dan Kelas memiliki halaman terpisah untuk operator dan wakasek, padahal Tahun Ajaran dan Kurikulum sudah menggunakan shared components.  
**Rekomendasi:** Gunakan pola shared component dengan `rolePrefix` seperti TA/Kurikulum.

#### L2. Recycle Bin Tidak Konsisten antar Role

| Modul | Operator | Wakasek |
|---|---|---|
| Tahun Ajaran | ✅ | ❌ |
| Kurikulum | ❌ | ❌ |
| Mapel | ✅ | ❌ |
| Program Pendidikan | ✅ | ✅ |
| Kelas | ✅ | ❌ |
| Rombel | ✅ | N/A |

#### L3. Soft Deletes Tidak Konsisten

| Model/Tabel | Soft Deletes |
|---|---|
| KurikulumTahunAjaran | ❌ — Hapus permanen |
| KurikulumJenisProgram | ❌ — Hapus permanen |
| MapelKelas | ❌ — Hapus permanen |
| rombel_siswas | ❌ — Hapus permanen |

#### L4. Kepsek Tidak Bisa Lihat Semua Modul Akademik

**Deskripsi:** Kepsek hanya punya `tahun_ajaran.view` dan `kurikulum.view`. Tidak bisa melihat Kelas, Mapel, Program Pendidikan, atau Rombel. Untuk peran pengawasan (oversight), ini terlalu terbatas.

#### L5. Role Non-Akademik Tanpa Akses Apapun

**Deskripsi:** 10 dari 14 role (guru, wali_kelas, guru_bk, siswa, orang_tua, bendahara, tata_usaha, pustakawan, admin_ppdb, admin_keuangan) tidak memiliki permission apapun terhadap modul akademik. Mereka tidak bisa mengetahui tahun ajaran yang aktif melalui API modul akademik.

#### L6. `wali_kelas` sebagai Role vs Assignment

**Deskripsi:** `wali_kelas` adalah role terpisah di RBAC, tapi assignment wali kelas dilakukan melalui `wali_kelas_id` pada tabel `rombongan_belajars`. Kedua mekanisme ini tidak tersinkronisasi — bisa ada user dengan role `wali_kelas` yang tidak di-assign ke rombel manapun, atau sebaliknya.

---

## 16. Ketergantungan Antarfitur

```mermaid
flowchart LR
    subgraph Foundation["Foundation (harus ada dulu)"]
        S["School"]
        TA["Tahun Ajaran"]
        K["Kurikulum"]
    end

    subgraph Academic["Struktur Akademik"]
        PP["Program Pendidikan"]
        M["Mapel"]
        KL["Kelas"]
    end

    subgraph Operational["Operasional"]
        R["Rombel"]
        PGM["Plot Guru Mapel"]
        JP["Jadwal Pelajaran"]
    end

    subgraph Users["Pengguna"]
        G["Guru"]
        SI["Siswa"]
    end

    S --> TA
    S --> K
    K --> PP
    K --> M
    K --> KL
    TA --> KL
    PP --> KL
    PP --> M
    TA --> R
    KL --> R
    G --> R
    SI --> R
    M --> PGM
    KL --> PGM
    G --> PGM
    TA --> PGM
    M --> JP
    KL --> JP
    G --> JP
    K -.->|implementasi| TA
```

### Urutan Dependensi (Harus Sequential)

1. **School** harus ada
2. **Tahun Ajaran** dibuat
3. **Kurikulum** dibuat
4. **Program Pendidikan** dibuat (terkait kurikulum)
5. **Mata Pelajaran** dibuat (terkait kurikulum + program)
6. **Kelas** dibuat (terkait TA + kurikulum + program)
7. **Rombel** dibuat (terkait kelas + TA)
8. **Siswa** di-assign ke rombel
9. **Guru** di-plot ke mapel + kelas
10. **Jadwal** dibuat (terkait mapel + kelas + guru)

### Dampak Perubahan

| Jika berubah... | Yang terdampak... |
|---|---|
| Tahun Ajaran dihapus/diarsipkan | Kelas, Rombel, Plot Guru, Jadwal, Kurikulum Implementasi |
| Kurikulum dinonaktifkan | Program Pendidikan, Kelas, Mapel, Struktur Kurikulum |
| Kelas dihapus | Rombel (cascade check), Mapel-Kelas, Plot Guru |
| Program Pendidikan dinonaktifkan | Kelas terkait, Mapel terkait |

---

## 17. Kesimpulan Kondisi Sistem

### Status Keseluruhan: 🟡 **Sebagian Besar Berjalan dengan Catatan Penting**

### Ringkasan per Modul

| Modul | Backend | Frontend | RBAC | Status Overall |
|---|---|---|---|---|
| **Tahun Ajaran** | ✅ Full CRUD + workflow | ✅ Shared components | ✅ 3 role | ✅ **Berjalan Penuh** |
| **Semester** | ✅ CRUD via TA controller | ✅ Terintegrasi di TA | ✅ Via TA permissions | ✅ **Berjalan Penuh** |
| **Kurikulum** | ✅ Full CRUD + implementasi + workflow + struktur | ✅ Shared components | ✅ 3 role + workflow | ✅ **Berjalan Penuh** |
| **Program Pendidikan** | ✅ Full CRUD | ✅ Halaman per-role | ✅ 2 role | ✅ **Berjalan Penuh** |
| **Mata Pelajaran** | ✅ Full CRUD + import | ✅ Halaman per-role | ✅ 2 role | ✅ **Berjalan Penuh** |
| **Kelas** | ✅ Full CRUD | ✅ Halaman per-role | ✅ 2 role | ✅ **Berjalan Penuh** |
| **Rombel** | ✅ Full CRUD + siswa mgmt | ✅ Operator only | ⚠️ 1 role saja | 🟡 **Berjalan (Terbatas)** |

### Hal-hal Positif

1. **RBAC yang terstruktur** — Permission berbasis `{module}.{action}`, dicek di middleware dan frontend
2. **Soft deletes** di mayoritas tabel — mendukung recycle bin
3. **Workflow kurikulum** — State machine yang terdefinisi baik dengan transition rules
4. **Shared components** — Pattern DRY yang baik untuk Tahun Ajaran dan Kurikulum
5. **Multi-tenant** — Semua tabel memiliki `school_id` (meskipun enforcement manual)
6. **Audit trail** — `created_by`, `updated_by` di beberapa entitas
7. **ULID** — Identifier publik yang aman (tidak expose sequential ID)

### Area yang Perlu Perbaikan (Prioritas)

1. **🔴 Multi-tenant isolation** — Implementasikan GlobalScope untuk mencegah data leakage
2. **🔴 Dual status kurikulum** — Klarifikasi dan konsolidasikan `status_implementasi` vs `workflow_status`
3. **🔴 Bidang wakasek** — Implementasikan enforcement atau hapus field jika tidak diperlukan
4. **🟡 Akses role non-operator** — Pertimbangkan view access untuk Kepsek, Guru, Wali Kelas terhadap modul akademik yang relevan
5. **🟡 Service layer** — Refactor business logic keluar dari controller
6. **🟡 FormRequest validation** — Buat class validasi yang reusable
7. **🟡 Konsistensi route key** — Standarkan penggunaan ULID atau ID
8. **🟢 Shared components** — Terapkan pola shared untuk Mapel, Program, Kelas (sekarang duplikat)
9. **🟢 Soft deletes** — Tambahkan ke pivot tables yang belum memilikinya

---

> **Catatan Akhir:** Audit ini berdasarkan analisis statis kode sumber. Tidak ada kode yang diubah, dihapus, atau ditambahkan selama proses audit. Semua temuan merujuk pada file dan implementasi aktual yang ditemukan di repository.
