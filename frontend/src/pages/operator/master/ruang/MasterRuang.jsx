import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { useAuth } from "../../../../contexts/AuthContext";
import {
  useRuangList,
  useRuangJenis,
  useSimpanRuang,
  useHapusRuang,
} from "@/hooks/api/useRuang";

const inputCls =
  "w-full px-3 py-2.5 bg-[#f2f4f3] border border-[#bfc9c4]/40 rounded-xl text-sm text-[#191c1c] outline-none focus:ring-2 focus:ring-[#7c3aed]/30 focus:border-[#7c3aed]";
const labelCls =
  "block text-xs font-semibold text-[#3f4945] mb-1.5 uppercase tracking-wide";

const KOSONG = {
  nama: "",
  kode: "",
  jenis: "kelas",
  kapasitas: "",
  gedung: "",
  keterangan: "",
  is_active: true,
};

function ModalRuang({ open, onClose, editData, jenisOpts }) {
  const isEdit = !!editData;
  const [form, setForm] = useState(KOSONG);
  const simpan = useSimpanRuang();

  useEffect(() => {
    if (!open) return;
    setForm(
      editData
        ? {
            nama: editData.nama ?? "",
            kode: editData.kode ?? "",
            jenis: editData.jenis ?? "kelas",
            kapasitas: editData.kapasitas ?? "",
            gedung: editData.gedung ?? "",
            keterangan: editData.keterangan ?? "",
            is_active: editData.is_active ?? true,
          }
        : KOSONG,
    );
  }, [open, editData]);

  if (!open) return null;

  const set = (k, v) => setForm((f) => ({ ...f, [k]: v }));

  const kirim = () =>
    simpan.mutate(
      {
        ulid: editData?.ulid,
        payload: {
          nama: form.nama.trim(),
          kode: form.kode.trim() || null,
          jenis: form.jenis,
          kapasitas: form.kapasitas === "" ? null : Number(form.kapasitas),
          gedung: form.gedung.trim() || null,
          keterangan: form.keterangan.trim() || null,
          is_active: form.is_active,
        },
      },
      { onSuccess: onClose },
    );

  return createPortal(
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4"
      onClick={onClose}
    >
      <div
        className="bg-white rounded-[1.5rem] shadow-2xl w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between px-6 py-4 border-b border-[#bfc9c4]/30 bg-[#f2f4f3]">
          <h3 className="text-base font-bold text-[#1e1b4b]">
            {isEdit ? "Edit Ruang" : "Tambah Ruang"}
          </h3>
          <button
            onClick={onClose}
            className="w-8 h-8 rounded-lg hover:bg-[#eceeed] flex items-center justify-center"
          >
            <span className="material-symbols-outlined text-[20px]">close</span>
          </button>
        </div>

        <div className="px-6 py-5 space-y-4 overflow-y-auto">
          <div>
            <label className={labelCls}>Nama Ruang *</label>
            <input
              className={inputCls}
              value={form.nama}
              maxLength={100}
              onChange={(e) => set("nama", e.target.value)}
              placeholder="Contoh: R-101 / Lab Komputer"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className={labelCls}>Jenis *</label>
              <select
                className={inputCls}
                value={form.jenis}
                onChange={(e) => set("jenis", e.target.value)}
              >
                {jenisOpts.map((j) => (
                  <option key={j.value} value={j.value}>
                    {j.label}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className={labelCls}>Kode</label>
              <input
                className={inputCls}
                value={form.kode}
                maxLength={20}
                onChange={(e) => set("kode", e.target.value)}
                placeholder="Opsional"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className={labelCls}>Kapasitas</label>
              <input
                type="number"
                min={1}
                max={1000}
                className={inputCls}
                value={form.kapasitas}
                onChange={(e) => set("kapasitas", e.target.value)}
              />
            </div>
            <div>
              <label className={labelCls}>Gedung / Lantai</label>
              <input
                className={inputCls}
                value={form.gedung}
                maxLength={100}
                onChange={(e) => set("gedung", e.target.value)}
                placeholder="Gedung A, Lt. 2"
              />
            </div>
          </div>
          <div>
            <label className={labelCls}>Keterangan</label>
            <textarea
              rows={2}
              className={inputCls}
              value={form.keterangan}
              maxLength={1000}
              onChange={(e) => set("keterangan", e.target.value)}
            />
          </div>
          {isEdit && (
            <label className="flex items-center gap-3 p-3 rounded-xl bg-[#f2f4f3] border border-[#bfc9c4]/30 cursor-pointer">
              <input
                type="checkbox"
                checked={form.is_active}
                onChange={(e) => set("is_active", e.target.checked)}
              />
              <span className="text-sm text-[#191c1c]">
                Ruang aktif{" "}
                <span className="text-[#707975]">
                  (nonaktif tidak muncul di pilihan form kelas)
                </span>
              </span>
            </label>
          )}
        </div>

        <div className="flex gap-3 px-6 py-4 border-t border-[#bfc9c4]/30">
          <button
            onClick={onClose}
            className="flex-1 py-2.5 rounded-xl border border-[#bfc9c4]/50 text-sm font-semibold hover:bg-[#f2f4f3]"
          >
            Batal
          </button>
          <button
            onClick={kirim}
            disabled={!form.nama.trim() || simpan.isPending}
            className="flex-1 py-2.5 rounded-xl text-white text-sm font-semibold disabled:opacity-50"
            style={{ background: "#7c3aed" }}
          >
            {simpan.isPending ? "Menyimpan..." : isEdit ? "Perbarui" : "Simpan"}
          </button>
        </div>
      </div>
    </div>,
    document.body,
  );
}

export default function MasterRuang() {
  const { hasPermission } = useAuth();
  const canManage = hasPermission("master_data.ruang.manage");

  const [search, setSearch] = useState("");
  const [jenis, setJenis] = useState("");
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [modalOpen, setModalOpen] = useState(false);
  const [editData, setEditData] = useState(null);

  const { data: jenisOpts = [] } = useRuangJenis();
  const { data, isLoading } = useRuangList({
    search: search || undefined,
    jenis: jenis || undefined,
    is_active: status === "" ? undefined : status,
    page,
    per_page: 15,
  });
  const hapus = useHapusRuang();

  const rows = data?.data ?? [];
  const lastPage = data?.meta?.last_page ?? 1;
  const total = data?.meta?.total ?? rows.length;

  const konfirmasiHapus = (r) => {
    if (window.confirm(`Hapus ruang "${r.nama}"?`)) hapus.mutate(r.ulid);
  };

  return (
    <div className="w-full space-y-8 pb-12">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1
            className="text-3xl font-extrabold text-[#1e1b4b]"
            style={{ fontFamily: "'Plus Jakarta Sans', sans-serif" }}
          >
            Data Ruang
          </h1>
          <p className="text-sm text-[#3f4945] mt-1">
            Master ruang fisik sekolah. Dipilih di form kelas dan ikut tersalin
            saat salin kelas antar tahun ajaran.
          </p>
        </div>
        {canManage && (
          <button
            onClick={() => {
              setEditData(null);
              setModalOpen(true);
            }}
            className="px-6 py-3 rounded-full text-white text-xs font-black uppercase tracking-widest"
            style={{ background: "#7c3aed" }}
          >
            + Tambah Ruang
          </button>
        )}
      </div>

      <div className="flex flex-wrap gap-3">
        <input
          className={inputCls + " max-w-xs"}
          placeholder="Cari nama, kode, gedung…"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
        />
        <select
          className={inputCls + " max-w-[200px]"}
          value={jenis}
          onChange={(e) => {
            setJenis(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Jenis: Semua</option>
          {jenisOpts.map((j) => (
            <option key={j.value} value={j.value}>
              {j.label}
            </option>
          ))}
        </select>
        <select
          className={inputCls + " max-w-[180px]"}
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
        >
          <option value="">Status: Semua</option>
          <option value="true">Aktif</option>
          <option value="false">Nonaktif</option>
        </select>
      </div>

      <div className="bg-white rounded-[1.5rem] border border-[#bfc9c4]/30 overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-[#f2f4f3] text-left text-xs uppercase tracking-wide text-[#3f4945]">
            <tr>
              <th className="px-5 py-3">Ruang</th>
              <th className="px-5 py-3">Jenis</th>
              <th className="px-5 py-3">Kapasitas</th>
              <th className="px-5 py-3">Gedung</th>
              <th className="px-5 py-3">Dipakai</th>
              <th className="px-5 py-3">Status</th>
              {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
            </tr>
          </thead>
          <tbody>
            {isLoading && (
              <tr>
                <td
                  colSpan={7}
                  className="px-5 py-10 text-center text-[#707975]"
                >
                  Memuat…
                </td>
              </tr>
            )}
            {!isLoading && rows.length === 0 && (
              <tr>
                <td
                  colSpan={7}
                  className="px-5 py-12 text-center text-[#707975]"
                >
                  Belum ada ruang.
                  {canManage ? " Klik “Tambah Ruang” untuk memulai." : ""}
                </td>
              </tr>
            )}
            {rows.map((r) => (
              <tr key={r.ulid} className="border-t border-[#bfc9c4]/20">
                <td className="px-5 py-3">
                  <div className="font-semibold text-[#191c1c]">{r.nama}</div>
                  {r.kode && (
                    <div className="text-xs text-[#707975]">{r.kode}</div>
                  )}
                </td>
                <td className="px-5 py-3">{r.jenis_label}</td>
                <td className="px-5 py-3">{r.kapasitas ?? "-"}</td>
                <td className="px-5 py-3">{r.gedung ?? "-"}</td>
                <td className="px-5 py-3">{r.jumlah_kelas ?? 0} kelas</td>
                <td className="px-5 py-3">
                  <span
                    className={`px-2.5 py-1 rounded-full text-xs font-semibold ${r.is_active ? "bg-emerald-50 text-emerald-700" : "bg-gray-100 text-gray-500"}`}
                  >
                    {r.is_active ? "Aktif" : "Nonaktif"}
                  </span>
                </td>
                {canManage && (
                  <td className="px-5 py-3 text-right whitespace-nowrap">
                    <button
                      className="px-2 text-[#7c3aed] font-semibold"
                      onClick={() => {
                        setEditData(r);
                        setModalOpen(true);
                      }}
                    >
                      Edit
                    </button>
                    <button
                      className="px-2 text-[#ba1a1a] font-semibold"
                      onClick={() => konfirmasiHapus(r)}
                    >
                      Hapus
                    </button>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <div className="flex items-center justify-between text-xs text-[#707975]">
        <span>{total} ruang</span>
        <div className="flex items-center gap-2">
          <button
            disabled={page <= 1}
            onClick={() => setPage((p) => p - 1)}
            className="px-3 py-1.5 rounded-lg border border-[#bfc9c4]/50 disabled:opacity-40"
          >
            Sebelumnya
          </button>
          <span>
            Hal. {page} / {lastPage}
          </span>
          <button
            disabled={page >= lastPage}
            onClick={() => setPage((p) => p + 1)}
            className="px-3 py-1.5 rounded-lg border border-[#bfc9c4]/50 disabled:opacity-40"
          >
            Berikutnya
          </button>
        </div>
      </div>

      <ModalRuang
        open={modalOpen}
        onClose={() => {
          setModalOpen(false);
          setEditData(null);
        }}
        editData={editData}
        jenisOpts={jenisOpts}
      />
    </div>
  );
}
