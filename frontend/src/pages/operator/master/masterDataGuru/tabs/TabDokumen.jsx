import { useState, useRef } from "react";
import { useAuth } from "../../../../../contexts/AuthContext";
import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import api from "../../../../../lib/axios";
import toast from "react-hot-toast";
import { BASE_URL, useFileDownload, fmtDate } from "./helpers";

/* ── Modal Riwayat Versi Dokumen ── */
function ModalVersions({ dokumen, guruUlid, onOpen, onClose }) {
  const { data: versions = [], isLoading } = useQuery({
    queryKey: ["guru-dokumen-versions", dokumen.id],
    queryFn: () =>
      api
        .get(
          `/operator/master-data/guru/${guruUlid}/dokumen/${dokumen.id}/versions`,
        )
        .then((r) => r.data.data),
  });

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg border border-gray-100 max-h-[80vh] flex flex-col">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-shrink-0">
          <div>
            <h3 className="font-bold text-gray-900 text-sm">Riwayat Versi</h3>
            <p className="text-xs text-gray-400 mt-0.5">
              {dokumen.nama_dokumen}
            </p>
          </div>
          <button
            onClick={onClose}
            className="p-1.5 rounded-lg text-gray-400 hover:bg-gray-100 transition-colors"
          >
            <span className="material-symbols-outlined text-[18px]">close</span>
          </button>
        </div>
        <div className="overflow-y-auto flex-1 p-4">
          {isLoading ? (
            <p className="text-sm text-gray-400 text-center py-8">Memuat...</p>
          ) : versions.length === 0 ? (
            <p className="text-sm text-gray-400 text-center py-8">
              Belum ada riwayat versi.
            </p>
          ) : (
            <div className="space-y-2">
              {versions.map((v) => (
                <div
                  key={v.id}
                  className="flex items-center gap-3 p-3 rounded-xl border border-gray-100 bg-gray-50"
                >
                  <div className="w-8 h-8 rounded-lg bg-primary/10 flex items-center justify-center flex-shrink-0">
                    <span className="text-[10px] font-black text-primary">
                      v{v.versi}
                    </span>
                  </div>
                  <div className="flex-1 min-w-0">
                    <p className="text-xs font-medium text-gray-800 truncate">
                      {v.original_filename ?? `Versi ${v.versi}`}
                    </p>
                    <p className="text-[10px] text-gray-400 mt-0.5">
                      {v.uploader?.name ?? "—"} ·{" "}
                      {new Date(v.created_at).toLocaleDateString("id-ID")}
                      {v.catatan && (
                        <>
                          {" "}
                          · <em>{v.catatan}</em>
                        </>
                      )}
                    </p>
                  </div>
                  <button
                    onClick={() => onOpen(v)}
                    className="p-1.5 rounded-lg text-primary hover:bg-primary/10 transition-colors"
                    title="Buka file versi ini"
                  >
                    <span className="material-symbols-outlined text-[15px]">
                      open_in_new
                    </span>
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

/* ── Modal Audit Log Dokumen ── */
function ModalAuditLog({ dokumen, guruUlid, onClose }) {
  const { data: logs = [], isLoading } = useQuery({
    queryKey: ["guru-dokumen-logs", dokumen.id],
    queryFn: () =>
      api
        .get(`/operator/master-data/guru/${guruUlid}/dokumen/${dokumen.id}/logs`)
        .then((r) => r.data.data),
  });

  const aksiIcon = {
    upload: { icon: "upload", cls: "text-blue-500 bg-blue-50" },
    replace: { icon: "sync", cls: "text-amber-500 bg-amber-50" },
    download: { icon: "download", cls: "text-gray-500 bg-gray-100" },
    preview: { icon: "visibility", cls: "text-gray-500 bg-gray-100" },
    approve: { icon: "check_circle", cls: "text-emerald-500 bg-emerald-50" },
    reject: { icon: "cancel", cls: "text-red-500 bg-red-50" },
    revisi: { icon: "edit_note", cls: "text-amber-600 bg-amber-50" },
    delete: { icon: "delete", cls: "text-red-400 bg-red-50" },
    restore: { icon: "restore", cls: "text-gray-500 bg-gray-100" },
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg border border-gray-100 max-h-[80vh] flex flex-col">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-shrink-0">
          <div>
            <h3 className="font-bold text-gray-900 text-sm">Audit Log</h3>
            <p className="text-xs text-gray-400 mt-0.5">
              {dokumen.nama_dokumen}
            </p>
          </div>
          <button
            onClick={onClose}
            className="p-1.5 rounded-lg text-gray-400 hover:bg-gray-100 transition-colors"
          >
            <span className="material-symbols-outlined text-[18px]">close</span>
          </button>
        </div>
        <div className="overflow-y-auto flex-1 p-4">
          {isLoading ? (
            <p className="text-sm text-gray-400 text-center py-8">Memuat...</p>
          ) : logs.length === 0 ? (
            <p className="text-sm text-gray-400 text-center py-8">
              Belum ada aktivitas.
            </p>
          ) : (
            <div className="space-y-2">
              {logs.map((log) => {
                const cfg = aksiIcon[log.aksi] ?? {
                  icon: "info",
                  cls: "text-gray-400 bg-gray-100",
                };
                return (
                  <div key={log.id} className="flex items-start gap-3">
                    <div
                      className={`w-7 h-7 rounded-lg flex items-center justify-center flex-shrink-0 ${cfg.cls}`}
                    >
                      <span className="material-symbols-outlined text-[14px]">
                        {cfg.icon}
                      </span>
                    </div>
                    <div className="flex-1 min-w-0 py-0.5">
                      <p className="text-xs font-semibold text-gray-800 capitalize">
                        {log.aksi}
                      </p>
                      {log.keterangan && (
                        <p className="text-[10px] text-gray-500 mt-0.5">
                          {log.keterangan}
                        </p>
                      )}
                      <p className="text-[10px] text-gray-400 mt-0.5">
                        {log.user?.name ?? "—"} ·{" "}
                        {new Date(log.created_at).toLocaleString("id-ID")}
                      </p>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

/* ── Modal Upload Dokumen ── */
const KATEGORI_DOKUMEN = [
  { value: "identitas", label: "Identitas" },
  { value: "kepegawaian", label: "Kepegawaian" },
  { value: "pendidikan", label: "Pendidikan" },
  { value: "sertifikasi", label: "Sertifikasi" },
  { value: "administrasi", label: "Administrasi" },
  { value: "penghargaan", label: "Penghargaan" },
  { value: "lainnya", label: "Lainnya" },
];

const INPUT_CLS =
  "w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary";

function Field({ label, error, children }) {
  return (
    <div>
      <label className="block text-xs font-semibold text-gray-600 mb-1">
        {label}
      </label>
      {children}
      {error && <p className="text-xs text-red-600 mt-1">{error}</p>}
    </div>
  );
}

function ModalUploadDokumen({ guruUlid, checklist, onClose, onSuccess }) {
  const [form, setForm] = useState({
    kategori: "",
    jenis_dokumen: "",
    nama_dokumen: "",
    nomor_dokumen: "",
    tanggal_dokumen: "",
    tanggal_berlaku: "",
    tanggal_kadaluarsa: "",
    penerbit: "",
    keterangan: "",
  });
  const [file, setFile] = useState(null);
  const [errors, setErrors] = useState({});
  const set = (k, v) => setForm((f) => ({ ...f, [k]: v }));

  // Jenis dokumen mengikuti checklist backend untuk kategori yang dipilih
  const jenisOptions = checklist.filter((c) => c.kategori === form.kategori);
  const jenisLabel = jenisOptions.find(
    (c) => c.jenis === form.jenis_dokumen,
  )?.label;

  const upload = useMutation({
    mutationFn: () => {
      const fd = new FormData();
      Object.entries(form).forEach(([k, v]) => {
        if (v !== "") fd.append(k, v);
      });
      // Nama default: label jenis dokumen (bukan kode teknisnya)
      if (!form.nama_dokumen && jenisLabel) fd.set("nama_dokumen", jenisLabel);
      fd.append("file", file);
      return api.post(`/operator/master-data/guru/${guruUlid}/dokumen`, fd, {
        headers: { "Content-Type": "multipart/form-data" },
      });
    },
    onSuccess: () => {
      toast.success("Dokumen berhasil diupload.");
      onSuccess();
    },
    onError: (e) => {
      setErrors(e.response?.data?.errors ?? {});
      toast.error(e.response?.data?.message ?? "Gagal upload dokumen.");
    },
  });

  const submit = (e) => {
    e.preventDefault();
    const err = {};
    if (!form.kategori) err.kategori = ["Kategori dokumen wajib dipilih."];
    if (!file) err.file = ["File dokumen wajib diupload."];
    setErrors(err);
    if (Object.keys(err).length === 0) upload.mutate();
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
      <form
        onSubmit={submit}
        className="bg-white rounded-2xl shadow-2xl w-full max-w-lg border border-gray-100 max-h-[90vh] flex flex-col"
      >
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-shrink-0">
          <h3 className="font-bold text-gray-900 text-sm">Upload Dokumen</h3>
          <button
            type="button"
            onClick={onClose}
            className="text-gray-400 hover:text-gray-700"
          >
            <span className="material-symbols-outlined text-[20px]">close</span>
          </button>
        </div>

        <div className="p-5 space-y-3 overflow-y-auto">
          <Field label="Kategori *" error={errors.kategori?.[0]}>
            <select
              className={INPUT_CLS}
              value={form.kategori}
              onChange={(e) => {
                set("kategori", e.target.value);
                set("jenis_dokumen", "");
              }}
            >
              <option value="">Pilih kategori</option>
              {KATEGORI_DOKUMEN.map((k) => (
                <option key={k.value} value={k.value}>
                  {k.label}
                </option>
              ))}
            </select>
          </Field>

          {jenisOptions.length > 0 && (
            <Field label="Jenis Dokumen" error={errors.jenis_dokumen?.[0]}>
              <select
                className={INPUT_CLS}
                value={form.jenis_dokumen}
                onChange={(e) => set("jenis_dokumen", e.target.value)}
              >
                <option value="">Lainnya / tidak ada di daftar</option>
                {jenisOptions.map((j) => (
                  <option key={j.jenis} value={j.jenis}>
                    {j.label}
                    {j.uploaded ? " (sudah ada)" : ""}
                  </option>
                ))}
              </select>
            </Field>
          )}

          <Field label="Nama Dokumen" error={errors.nama_dokumen?.[0]}>
            <input
              className={INPUT_CLS}
              value={form.nama_dokumen}
              onChange={(e) => set("nama_dokumen", e.target.value)}
              placeholder={jenisLabel ?? "Contoh: Ijazah S1 Pendidikan"}
            />
          </Field>

          <div className="grid grid-cols-2 gap-3">
            <Field label="Nomor Dokumen" error={errors.nomor_dokumen?.[0]}>
              <input
                className={INPUT_CLS}
                value={form.nomor_dokumen}
                onChange={(e) => set("nomor_dokumen", e.target.value)}
              />
            </Field>
            <Field label="Penerbit" error={errors.penerbit?.[0]}>
              <input
                className={INPUT_CLS}
                value={form.penerbit}
                onChange={(e) => set("penerbit", e.target.value)}
              />
            </Field>
            <Field label="Tanggal Dokumen" error={errors.tanggal_dokumen?.[0]}>
              <input
                type="date"
                className={INPUT_CLS}
                value={form.tanggal_dokumen}
                onChange={(e) => set("tanggal_dokumen", e.target.value)}
              />
            </Field>
            <Field label="Berlaku Sejak" error={errors.tanggal_berlaku?.[0]}>
              <input
                type="date"
                className={INPUT_CLS}
                value={form.tanggal_berlaku}
                onChange={(e) => set("tanggal_berlaku", e.target.value)}
              />
            </Field>
            <Field label="Kadaluarsa" error={errors.tanggal_kadaluarsa?.[0]}>
              <input
                type="date"
                className={INPUT_CLS}
                value={form.tanggal_kadaluarsa}
                onChange={(e) => set("tanggal_kadaluarsa", e.target.value)}
              />
            </Field>
          </div>

          <Field label="Keterangan" error={errors.keterangan?.[0]}>
            <textarea
              rows={2}
              className={INPUT_CLS}
              value={form.keterangan}
              onChange={(e) => set("keterangan", e.target.value)}
            />
          </Field>

          <Field
            label="File * (PDF/JPG/PNG, maks 10MB)"
            error={errors.file?.[0]}
          >
            <input
              type="file"
              accept=".pdf,.jpg,.jpeg,.png"
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
              className="block w-full text-sm text-gray-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-primary/10 file:text-primary file:font-medium"
            />
          </Field>
        </div>

        <div className="flex justify-end gap-2 px-5 py-4 border-t border-gray-100 flex-shrink-0">
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 rounded-xl text-sm text-gray-600 hover:bg-gray-100"
          >
            Batal
          </button>
          <button
            type="submit"
            disabled={upload.isPending}
            className="px-4 py-2 rounded-xl text-sm font-medium bg-primary text-white hover:bg-primary/90 disabled:opacity-50"
          >
            {upload.isPending ? "Mengupload..." : "Upload"}
          </button>
        </div>
      </form>
    </div>
  );
}

/* ── Modal Tolak Dokumen ── */
function ModalRejectDokumen({ dokumen, loading, onClose, onSubmit }) {
  const [alasan, setAlasan] = useState("");

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md border border-gray-100">
        <div className="px-5 py-4 border-b border-gray-100">
          <h3 className="font-bold text-gray-900 text-sm">Tolak Dokumen</h3>
          <p className="text-xs text-gray-400 mt-0.5">{dokumen.nama_dokumen}</p>
        </div>
        <div className="p-5">
          <Field label="Alasan penolakan *">
            <textarea
              rows={3}
              maxLength={500}
              className={INPUT_CLS}
              value={alasan}
              onChange={(e) => setAlasan(e.target.value)}
              placeholder="Contoh: Foto buram, mohon upload ulang."
            />
          </Field>
        </div>
        <div className="flex justify-end gap-2 px-5 py-4 border-t border-gray-100">
          <button
            onClick={onClose}
            className="px-4 py-2 rounded-xl text-sm text-gray-600 hover:bg-gray-100"
          >
            Batal
          </button>
          <button
            disabled={!alasan.trim() || loading}
            onClick={() => onSubmit(alasan.trim())}
            className="px-4 py-2 rounded-xl text-sm font-medium bg-red-600 text-white hover:bg-red-700 disabled:opacity-50"
          >
            {loading ? "Menyimpan..." : "Tolak"}
          </button>
        </div>
      </div>
    </div>
  );
}

const STATUS_DOKUMEN = {
  menunggu_review: { label: "Menunggu", cls: "bg-yellow-100 text-yellow-700" },
  disetujui: { label: "Disetujui", cls: "bg-green-100 text-green-700" },
  ditolak: { label: "Ditolak", cls: "bg-red-100 text-red-700" },
  perlu_revisi: { label: "Perlu Revisi", cls: "bg-orange-100 text-orange-700" },
  kadaluarsa: { label: "Kadaluarsa", cls: "bg-gray-200 text-gray-700" },
  belum_upload: { label: "Belum Upload", cls: "bg-gray-100 text-gray-600" },
};

/**
 * TabDokumen — Tab 5: Manajemen Dokumen Guru
 */
export default function TabDokumen({ guruUlid, guru }) {
  const { hasPermission } = useAuth();
  const canCreate = hasPermission("master_data.guru.create");
  const canUpdate = hasPermission("master_data.guru.update");
  const canDelete = hasPermission("master_data.guru.delete");
  const canApprove = hasPermission("dms.approve");

  // File privat: diambil lewat API (bawa token), lalu dibuka di tab baru
  const bukaFile = async (suffix) => {
    const w = window.open("", "_blank"); // dibuka dulu agar tidak diblok popup blocker
    try {
      const res = await api.get(
        `/operator/master-data/guru/${guruUlid}/dokumen/${suffix}`,
        { params: { inline: 1 }, responseType: "blob" },
      );
      const url = URL.createObjectURL(res.data);
      if (w) w.location.href = url;
      setTimeout(() => URL.revokeObjectURL(url), 60_000);
    } catch {
      w?.close();
      toast.error("Gagal membuka dokumen.");
    }
  };

  const queryClient = useQueryClient();
  const [modalUpload, setModalUpload] = useState(false);
  const [modalEdit, setModalEdit] = useState(null);
  const [showChecklist, setShowChecklist] = useState(false);
  const [modalVersions, setModalVersions] = useState(null);
  const [modalLogs, setModalLogs] = useState(null);
  const [modalReject, setModalReject] = useState(null);
  const [modalPreview, setModalPreview] = useState(null);
  const fileRef = useRef();

  const approveDokumen = useMutation({
    mutationFn: (id) =>
      api.patch(`/operator/master-data/guru/${guruUlid}/dokumen/${id}/approve`),
    onSuccess: () => {
      toast.success("Dokumen disetujui.");
      queryClient.invalidateQueries({ queryKey: ["guru-dokumen", guruUlid] });
    },
    onError: (e) => toast.error(e.response?.data?.message ?? "Gagal approve."),
  });

  const rejectDokumen = useMutation({
    mutationFn: ({ id, alasan }) =>
      api.patch(`/operator/master-data/guru/${guruUlid}/dokumen/${id}/reject`, {
        alasan,
      }),
    onSuccess: () => {
      toast.success("Dokumen ditolak.");
      queryClient.invalidateQueries({ queryKey: ["guru-dokumen", guruUlid] });
      setModalReject(null);
    },
    onError: (e) => toast.error(e.response?.data?.message ?? "Gagal reject."),
  });
  const { data: dokumenResponse, isLoading } = useQuery({
    queryKey: ["guru-dokumen", guruUlid],
    queryFn: () =>
      api
        .get(`/operator/master-data/guru/${guruUlid}/dokumen`)
        .then((r) => r.data.data),
  });

  // Backend: { data: { dokumens: [...], statistik: {...}, checklist: [...] } }
  const dokumens = dokumenResponse?.dokumens ?? [];
  const statistik = dokumenResponse?.statistik ?? {
    total: 0,
    disetujui: 0,
    menunggu: 0,
    ditolak: 0,
    persen: 0,
  };
  const checklist = dokumenResponse?.checklist ?? [];
  const deleteDokumen = useMutation({
    mutationFn: (id) =>
      api.delete(`/operator/master-data/guru/${guruUlid}/dokumen/${id}`),
    onSuccess: () => {
      toast.success("Dokumen dihapus.");
      queryClient.invalidateQueries({ queryKey: ["guru-dokumen", guruUlid] });
    },
    onError: (e) =>
      toast.error(e.response?.data?.message ?? "Gagal menghapus."),
  });

  return (
    <div className="space-y-6">
      {/* Summary Header */}
      <div className="bg-white rounded-[16px] border border-outline-variant/30 shadow-sm p-6">
        <div className="flex items-center justify-between mb-4">
          <div>
            <h3 className="font-section-title text-section-title text-text-primary">
              Dokumen Guru
            </h3>
            <p className="text-sm text-text-secondary">
              Kelola berkas identitas, ijazah, SK, dan sertifikat
            </p>
          </div>
          {canCreate && (
            <button
              onClick={() => setModalUpload(true)}
              className="px-4 py-2 bg-primary text-white rounded-xl text-sm font-medium hover:bg-primary/90 transition-colors flex items-center gap-2"
            >
              <span className="material-symbols-outlined text-[18px]">
                upload_file
              </span>{" "}
              Upload Dokumen
            </button>
          )}
        </div>

        {/* Mini stats */}
        <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
          <div className="p-3 bg-surface-container-low rounded-xl">
            <p className="text-xs text-text-secondary">Total Dokumen</p>
            <p className="text-lg font-bold text-text-primary">
              {statistik.total}
            </p>
          </div>
          <div className="p-3 bg-green-50 rounded-xl">
            <p className="text-xs text-green-700">Disetujui</p>
            <p className="text-lg font-bold text-green-700">
              {statistik.disetujui}
            </p>
          </div>
          <div className="p-3 bg-amber-50 rounded-xl">
            <p className="text-xs text-amber-700">Menunggu Verifikasi</p>
            <p className="text-lg font-bold text-amber-700">
              {statistik.menunggu}
            </p>
          </div>
          <div className="p-3 bg-red-50 rounded-xl">
            <p className="text-xs text-red-700">Ditolak / Revisi</p>
            <p className="text-lg font-bold text-red-700">
              {statistik.ditolak}
            </p>
          </div>
        </div>
      </div>

      {/* Dokumen List */}
      <div className="bg-white rounded-[16px] border border-outline-variant/30 shadow-sm p-6">
        {isLoading ? (
          <p className="text-sm text-text-secondary text-center py-8">
            Memuat dokumen...
          </p>
        ) : dokumens.length === 0 ? (
          <p className="text-sm text-text-secondary text-center py-8">
            Belum ada dokumen yang diupload.
          </p>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {dokumens.map((d) => (
              <div
                key={d.id}
                className="p-4 rounded-xl border border-border-light bg-surface-container-low/30 hover:bg-surface-container-low transition-colors space-y-2"
              >
                <div className="flex items-start justify-between">
                  <div>
                    <span className="text-xs font-semibold text-primary uppercase">
                      {d.kategori}
                    </span>
                    <h4 className="font-semibold text-text-primary text-sm">
                      {d.nama_dokumen}
                    </h4>
                  </div>
                  <span
                    className={`text-xs px-2 py-0.5 rounded-full font-bold ${
                      (
                        STATUS_DOKUMEN[d.status] ??
                        STATUS_DOKUMEN.menunggu_review
                      ).cls
                    }`}
                  >
                    {
                      (
                        STATUS_DOKUMEN[d.status] ??
                        STATUS_DOKUMEN.menunggu_review
                      ).label
                    }
                  </span>
                </div>
                {d.file_path && (
                  <p className="text-xs text-text-secondary truncate">
                    File: {d.original_filename ?? d.file_path}
                  </p>
                )}
                <div className="flex items-center gap-2 pt-2 border-t border-border-light">
                  {d.file_path && (
                    <button
                      onClick={() => bukaFile(`${d.id}/download`)}
                      className="text-xs text-primary font-medium hover:underline flex items-center gap-1"
                    >
                      <span className="material-symbols-outlined text-[14px]">
                        visibility
                      </span>{" "}
                      Lihat
                    </button>
                  )}
                  <button
                    onClick={() => setModalVersions(d)}
                    className="text-xs text-text-secondary hover:text-text-primary"
                  >
                    Versi
                  </button>
                  <button
                    onClick={() => setModalLogs(d)}
                    className="text-xs text-text-secondary hover:text-text-primary"
                  >
                    Log
                  </button>
                  {canApprove && d.status === "menunggu_review" && (
                    <>
                      <button
                        onClick={() => approveDokumen.mutate(d.id)}
                        className="text-xs text-green-600 font-semibold hover:underline ml-auto"
                      >
                        Approve
                      </button>
                      <button
                        onClick={() => setModalReject(d)}
                        className="text-xs text-red-600 font-semibold hover:underline"
                      >
                        Reject
                      </button>
                    </>
                  )}
                  {canDelete && (
                    <button
                      onClick={() =>
                        confirm("Hapus dokumen ini?") &&
                        deleteDokumen.mutate(d.id)
                      }
                      className="text-xs text-red-500 hover:underline ml-auto"
                    >
                      Hapus
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {modalUpload && (
        <ModalUploadDokumen
          guruUlid={guruUlid}
          checklist={checklist}
          onClose={() => setModalUpload(false)}
          onSuccess={() => {
            queryClient.invalidateQueries({
              queryKey: ["guru-dokumen", guruUlid],
            });
            setModalUpload(false);
          }}
        />
      )}
      {modalReject && (
        <ModalRejectDokumen
          dokumen={modalReject}
          loading={rejectDokumen.isPending}
          onClose={() => setModalReject(null)}
          onSubmit={(alasan) =>
            rejectDokumen.mutate({ id: modalReject.id, alasan })
          }
        />
      )}
      {modalVersions && (
        <ModalVersions
          dokumen={modalVersions}
          guruUlid={guruUlid}
          onOpen={(v) =>
            bukaFile(`${modalVersions.id}/versions/${v.id}/download`)
          }
          onClose={() => setModalVersions(null)}
        />
      )}
      {modalLogs && (
        <ModalAuditLog
          dokumen={modalLogs}
          guruUlid={guruUlid}
          onClose={() => setModalLogs(null)}
        />
      )}
    </div>
  );
}
