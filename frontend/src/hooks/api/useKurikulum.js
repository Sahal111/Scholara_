import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import { createContext, useContext } from "react";
import api from "../../lib/axios";
import toast from "react-hot-toast";
import { programKeys } from "./useProgramPendidikan";

const BASE = "/operator/master-data/kurikulum";

// Default = API tenant. Superadmin menimpanya (read-only per sekolah) lewat provider.
const BaseCtx = createContext(BASE);
export const KurikulumBaseProvider = BaseCtx.Provider;

// ── Query keys ────────────────────────────────────────────────────────────────
export const kurikulumKeys = {
  all: ["kurikulum"],
  lists: () => [...kurikulumKeys.all, "list"],
  list: (filters) => [...kurikulumKeys.lists(), filters],
  details: () => [...kurikulumKeys.all, "detail"],
  detail: (ulid) => [...kurikulumKeys.details(), ulid],
  dropdowns: () => [...kurikulumKeys.all, "dropdown"],
  dropdown: () => [...kurikulumKeys.dropdowns()],
  // BUG 4 FIX: tambah keys untuk trash dan tahun ajaran
  trashes: () => [...kurikulumKeys.all, "trash"],
  trash: (filters) => [...kurikulumKeys.trashes(), filters],
  tahunAjarans: () => [...kurikulumKeys.all, "tahun-ajaran"],
  tahunAjaran: (tahunAjaranId) => [
    ...kurikulumKeys.tahunAjarans(),
    tahunAjaranId,
  ],
};
// ── Permission helpers — RBAC Kurikulum ──────────────────────────────────────
/**
 * Status workflow Kurikulum (sinkron dengan backend jika ada).
 * Untuk sekarang kurikulum pakai is_active boolean,
 * bukan status enum seperti TahunAjaran.
 */
export const KURIKULUM_STATUS = {
  ACTIVE: "active",
  INACTIVE: "inactive",
  DELETED: "deleted",
};

/**
 * Tentukan aksi yang boleh ditampilkan di UI kurikulum
 * berdasarkan role + kondisi kurikulum saat ini.
 *
 * RBAC Kurikulum:
 *   - Wakasek → full CRUD + activate/deactivate
 *   - Kepsek  → view only (approve jika ada workflow di masa depan)
 *   - Operator → view only (READ sesuai PROJECT_CONTEXT.md)
 *   - Guru    → view only
 *
 * @param {object} k       - objek Kurikulum dari API
 * @param {object} perms   - { canManageKurikulum, canViewKurikulum }
 */
export function getKurikulumActions(k, perms = {}) {
  const { canManageKurikulum = false } = perms;
  const isActive = !!k?.is_active;
  const isDeleted = !!k?.deleted_at;

  return {
    showDetail: true,
    showEdit: canManageKurikulum && !isDeleted,
    showActivate: canManageKurikulum && !isActive && !isDeleted,
    showDeactivate: canManageKurikulum && isActive && !isDeleted,
    showDelete: canManageKurikulum && !isDeleted,
    showRestore: canManageKurikulum && isDeleted,
  };
}

// ── Queries ───────────────────────────────────────────────────────────────────
export function useKurikulumList(params = {}) {
  return useQuery({
    queryKey: kurikulumKeys.list(params),
    queryFn: async () => {
      const { data } = await api.get(BASE, { params });
      return data;
    },
    placeholderData: (prev) => prev,
    staleTime: 30_000,
  });
}

export function useKurikulumDetail(ulid) {
  return useQuery({
    queryKey: kurikulumKeys.detail(ulid),
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/${ulid}`);
      return data;
    },
    enabled: !!ulid,
  });
}

export function useAturanProgram(ulid) {
  return useQuery({
    queryKey: [...kurikulumKeys.all, "aturan-program", ulid],
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/${ulid}/aturan-program`);
      return data;
    },
    enabled: !!ulid,
  });
}

export function useSimpanAturanProgram() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ ulid, jenis }) =>
      api.put(`${BASE}/${ulid}/aturan-program`, { jenis }),
    onSuccess: (_, { ulid }) => {
      qc.invalidateQueries({
        queryKey: [...kurikulumKeys.all, "aturan-program", ulid],
      });
      // Dropdown jenis di halaman Program Pendidikan ikut berubah.
      qc.invalidateQueries({ queryKey: ["program-pendidikan"] });
      qc.invalidateQueries({ queryKey: programKeys.all });
      toast.success("Aturan program kurikulum disimpan.");
    },
    onError: (err) =>
      toast.error(err.response?.data?.message ?? "Gagal menyimpan aturan."),
  });
}

export function useKurikulumDropdown() {
  return useQuery({
    queryKey: kurikulumKeys.dropdown(),
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/dropdown`);
      return data;
    },
    staleTime: 60_000,
  });
}

export function useKurikulumStats() {
  return useQuery({
    queryKey: [...kurikulumKeys.all, "stats"],
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/stats`);
      return data;
    },
    staleTime: 30_000,
  });
}

// BUG 4 FIX: query trash (recycle bin)
export function useKurikulumTrash(params = {}) {
  return useQuery({
    queryKey: kurikulumKeys.trash(params),
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/trash`, { params });
      return data;
    },
    placeholderData: (prev) => prev,
    staleTime: 30_000,
  });
}

// BUG 4 FIX: kurikulum yang berlaku di tahun ajaran tertentu
export function useKurikulumUntukTahunAjaran(tahunAjaranId) {
  return useQuery({
    queryKey: kurikulumKeys.tahunAjaran(tahunAjaranId),
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/tahun-ajaran/${tahunAjaranId}`);
      return data;
    },
    enabled: !!tahunAjaranId,
    staleTime: 30_000,
  });
}

// ── Mutations ─────────────────────────────────────────────────────────────────
export function useCreateKurikulum() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (payload) => api.post(BASE, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.lists() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.dropdowns() });
      toast.success("Kurikulum berhasil ditambahkan.");
    },
    onError: (err) => {
      const msg = err.response?.data?.message ?? "Gagal menambahkan kurikulum.";
      toast.error(msg);
    },
  });
}

export function useSalinKurikulumPlatform() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ulid) => api.post(`${BASE}/${ulid}/salin`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.all });
      toast.success(
        "Disalin jadi kurikulum sekolah. Silakan ubah sesuai kebutuhan.",
      );
    },
    onError: (err) =>
      toast.error(err.response?.data?.message ?? "Gagal menyalin kurikulum."),
  });
}

export function useUpdateKurikulum() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ ulid, ...payload }) => api.put(`${BASE}/${ulid}`, payload),
    onSuccess: (_, { ulid }) => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.lists() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.detail(ulid) });
      qc.invalidateQueries({ queryKey: kurikulumKeys.dropdowns() });
      toast.success("Kurikulum berhasil diperbarui.");
    },
    onError: (err) => {
      const msg = err.response?.data?.message ?? "Gagal memperbarui kurikulum.";
      toast.error(msg);
    },
  });
}

export function useDeactivateKurikulum() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ulid) => api.patch(`${BASE}/${ulid}/deactivate`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.lists() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.dropdowns() });
      toast.success("Kurikulum disembunyikan dari pilihan sekolah.");
    },
    onError: (err) => {
      const msg =
        err.response?.data?.message ?? "Gagal menonaktifkan kurikulum.";
      toast.error(msg);
    },
  });
}

// BUG 4 FIX: activate kurikulum yang sebelumnya dinonaktifkan
export function useActivateKurikulum() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ulid) => api.patch(`${BASE}/${ulid}/activate`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.lists() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.dropdowns() });
      toast.success("Kurikulum ditampilkan kembali di pilihan sekolah.");
    },
    onError: (err) => {
      const msg =
        err.response?.data?.message ?? "Gagal mengaktifkan kurikulum.";
      toast.error(msg);
    },
  });
}

export function useDeleteKurikulum() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ulid) => api.delete(`${BASE}/${ulid}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.lists() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.dropdowns() });
      toast.success("Kurikulum berhasil dihapus.");
    },
    onError: (err) => {
      const msg = err.response?.data?.message ?? "Gagal menghapus kurikulum.";
      toast.error(msg);
    },
  });
}

// BUG 4 FIX: restore dari recycle bin
export function useRestoreKurikulum() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ulid) => api.patch(`${BASE}/${ulid}/restore`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.lists() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.trashes() });
      qc.invalidateQueries({ queryKey: kurikulumKeys.dropdowns() });
      toast.success("Kurikulum berhasil dipulihkan.");
    },
    onError: (err) => {
      const msg = err.response?.data?.message ?? "Gagal memulihkan kurikulum.";
      toast.error(msg);
    },
  });
}

// BUG 4 FIX: daftarkan kurikulum ke tahun ajaran
export function useDaftarkanKurikulumKeTahunAjaran() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (payload) =>
      api.post(`${BASE}/tahun-ajaran/daftarkan`, payload),
    onSuccess: (res, { tahun_ajaran_ulid }) => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.tahunAjarans() });
      qc.invalidateQueries({ queryKey: [...implementasiKeys.all, "list"] });
      // Invalidate detail tahun ajaran yang bersangkutan jika diketahui
      if (tahun_ajaran_ulid) {
        qc.invalidateQueries({
          queryKey: kurikulumKeys.tahunAjaran(tahun_ajaran_ulid),
        });
      }
      toast.success("Kurikulum berhasil didaftarkan ke tahun ajaran.");
      (res.data?.data?.peringatan ?? []).forEach((p) =>
        toast(p, { icon: "⚠️", duration: 8000 }),
      );
    },
    onError: (err) => {
      const msg =
        err.response?.data?.message ??
        "Gagal mendaftarkan kurikulum ke tahun ajaran.";
      toast.error(msg);
    },
  });
}

// Pratinjau salin implementasi dari TA lain (dry_run, tidak menulis apa pun)
export function usePratinjauSalinImplementasi() {
  return useMutation({
    mutationFn: (payload) =>
      api.post(`${BASE}/tahun-ajaran/salin-implementasi`, payload),
    onError: (err) =>
      toast.error(
        err.response?.data?.message ?? "Gagal memuat pratinjau salinan.",
      ),
  });
}

// Salin implementasi + struktur dari TA lain (hasil: Draft)
export function useSalinImplementasi() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (payload) =>
      api.post(`${BASE}/tahun-ajaran/salin-implementasi`, payload),
    onSuccess: (res, { tahun_ajaran_tujuan_ulid }) => {
      qc.invalidateQueries({ queryKey: kurikulumKeys.tahunAjarans() });
      qc.invalidateQueries({ queryKey: [...implementasiKeys.all, "list"] });
      if (tahun_ajaran_tujuan_ulid) {
        qc.invalidateQueries({
          queryKey: kurikulumKeys.tahunAjaran(tahun_ajaran_tujuan_ulid),
        });
      }
      toast.success(res.data?.message || "Kurikulum berhasil disalin.");
    },
    onError: (err) =>
      toast.error(err.response?.data?.message ?? "Gagal menyalin kurikulum."),
  });
}

// ── Workflow implementasi kurikulum ──────────────────────────────────────────
// DRAFT → UNDER_REVIEW → APPROVED → ACTIVE → COMPLETED
// (tolak: UNDER_REVIEW → DRAFT)
//
// Wakasek: ajukan-review, selesaikan | Kepsek: setujui, tolak, aktifkan
// Semua berbasis ULID implementasi (kurikulum_tahun_ajarans.ulid).

export const implementasiKeys = {
  all: ["kurikulum-implementasi"],
  detail: (ulid) => [...implementasiKeys.all, "detail", ulid],
};

// ── Ubah / hapus implementasi (hanya DRAFT, wakasek) ─────────────────────────
function useAksiImplementasi(fn, pesan) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: implementasiKeys.all });
      qc.invalidateQueries({ queryKey: kurikulumKeys.tahunAjarans() });
      toast.success(pesan);
      (res.data?.data?.peringatan ?? []).forEach((p) =>
        toast(p, { icon: "⚠️", duration: 8000 }),
      );
    },
    onError: (err) => toast.error(err.response?.data?.message ?? "Aksi gagal."),
  });
}

export const useUbahImplementasi = () =>
  useAksiImplementasi(
    ({ ulid, ...payload }) => api.put(`${BASE}/implementasi/${ulid}`, payload),
    "Implementasi kurikulum diperbarui.",
  );

export const useHapusImplementasi = () =>
  useAksiImplementasi(
    (ulid) => api.delete(`${BASE}/implementasi/${ulid}`),
    "Implementasi kurikulum dihapus.",
  );

/** Detail implementasi + status + aksi_tersedia (sudah difilter permission). */
export function useImplementasiKurikulum(ulid) {
  const base = useContext(BaseCtx);
  return useQuery({
    queryKey: implementasiKeys.detail(ulid),
    queryFn: async () => {
      const { data } = await api.get(`${base}/implementasi/${ulid}`);
      return data;
    },
    enabled: !!ulid,
  });
}

/** Daftar implementasi satu sekolah (lintas tahun ajaran). */
export function useDaftarImplementasi() {
  const base = useContext(BaseCtx);
  return useQuery({
    queryKey: [...implementasiKeys.all, "list", base],
    queryFn: async () => {
      const { data } = await api.get(`${base}/implementasi`);
      return data;
    },
  });
}

function useWorkflowImplementasi(aksi, pesanSukses, pesanGagal) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ ulid, ...body }) =>
      api.patch(`${BASE}/implementasi/${ulid}/${aksi}`, body),
    onSuccess: (_, { ulid }) => {
      qc.invalidateQueries({ queryKey: implementasiKeys.detail(ulid) });
      qc.invalidateQueries({
        queryKey: [...implementasiKeys.all, "list"],
      });
      qc.invalidateQueries({ queryKey: kurikulumKeys.tahunAjarans() });
      // status implementasi menentukan jenis program yang tersedia
      qc.invalidateQueries({ queryKey: programKeys.all });
      toast.success(pesanSukses);
    },
    onError: (err) => {
      toast.error(err.response?.data?.message ?? pesanGagal);
    },
  });
}

/** WAKASEK: DRAFT → UNDER_REVIEW. payload: { ulid } */
export function useAjukanReviewImplementasi() {
  return useWorkflowImplementasi(
    "ajukan-review",
    "Struktur kurikulum diajukan. Menunggu review kepala sekolah.",
    "Gagal mengajukan review.",
  );
}

/** KEPSEK: UNDER_REVIEW → APPROVED. payload: { ulid, catatan? } */
export function useSetujuiImplementasi() {
  return useWorkflowImplementasi(
    "setujui",
    "Struktur kurikulum disetujui.",
    "Gagal menyetujui struktur kurikulum.",
  );
}

/** KEPSEK: UNDER_REVIEW → DRAFT. payload: { ulid, catatan } (wajib) */
export function useTolakImplementasi() {
  return useWorkflowImplementasi(
    "tolak",
    "Struktur kurikulum dikembalikan ke draft.",
    "Gagal menolak struktur kurikulum.",
  );
}

/** KEPSEK: APPROVED → ACTIVE. payload: { ulid } */
export function useAktifkanImplementasi() {
  return useWorkflowImplementasi(
    "aktifkan",
    "Kurikulum berhasil diaktifkan.",
    "Gagal mengaktifkan kurikulum.",
  );
}

/** WAKASEK: ACTIVE → COMPLETED. payload: { ulid } */
export function useSelesaikanImplementasi() {
  return useWorkflowImplementasi(
    "selesaikan",
    "Kurikulum ditandai selesai.",
    "Gagal menyelesaikan kurikulum.",
  );
}

// ── Struktur kurikulum (mapel + alokasi JP per tingkat) ──────────────────────
// Hanya bisa diubah saat implementasi berstatus DRAFT (impl.is_editable).
// GET perlu permission view; tambah/ubah/hapus perlu manage.

export const strukturKeys = {
  all: ["kurikulum-struktur"],
  list: (implementasiUlid, filter = {}) => [
    ...strukturKeys.all,
    "list",
    implementasiUlid,
    filter,
  ],
};

/** Daftar baris struktur milik satu implementasi. */
export function useStrukturKurikulum(implementasiUlid, filter = {}) {
  const base = useContext(BaseCtx);
  return useQuery({
    queryKey: strukturKeys.list(implementasiUlid, filter),
    queryFn: async () => {
      const { data } = await api.get(
        `${base}/implementasi/${implementasiUlid}/struktur`,
        { params: filter },
      );
      return data;
    },
    enabled: !!implementasiUlid,
  });
}

function useMutasiStruktur(buatRequest, pesanSukses, pesanGagal) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: buatRequest,
    onSuccess: (_, { implementasiUlid }) => {
      qc.invalidateQueries({ queryKey: strukturKeys.all });
      // jumlah_struktur & status editable ada di detail implementasi
      if (implementasiUlid) {
        qc.invalidateQueries({
          queryKey: implementasiKeys.detail(implementasiUlid),
        });
      }
      toast.success(pesanSukses);
    },
    onError: (err) => {
      toast.error(err.response?.data?.message ?? pesanGagal);
    },
  });
}

/**
 * Tambah mapel ke struktur.
 * payload: { implementasiUlid, mapel_ulid, tingkat, alokasi_jp_minggu,
 *            alokasi_jp_tahun?, kelompok?, jenis_komponen?, is_wajib?, urutan_rapor? }
 */
export function useTambahStruktur() {
  return useMutasiStruktur(
    ({ implementasiUlid, ...body }) =>
      api.post(`${BASE}/implementasi/${implementasiUlid}/struktur`, body),
    "Mata pelajaran ditambahkan ke struktur.",
    "Gagal menambahkan mata pelajaran.",
  );
}

/**
 * Ubah baris struktur (mapel & tingkat tidak bisa diubah).
 * payload: { ulid, implementasiUlid, alokasi_jp_minggu?, alokasi_jp_tahun?,
 *            kelompok?, jenis_komponen?, is_wajib?, urutan_rapor? }
 */
export function useUbahStruktur() {
  return useMutasiStruktur(
    ({ ulid, implementasiUlid: _impl, ...body }) =>
      api.put(`${BASE}/struktur/${ulid}`, body),
    "Struktur kurikulum diperbarui.",
    "Gagal memperbarui struktur.",
  );
}

/** payload: { ulid, implementasiUlid } */
export function useHapusStruktur() {
  return useMutasiStruktur(
    ({ ulid }) => api.delete(`${BASE}/struktur/${ulid}`),
    "Mata pelajaran dihapus dari struktur.",
    "Gagal menghapus dari struktur.",
  );
}
