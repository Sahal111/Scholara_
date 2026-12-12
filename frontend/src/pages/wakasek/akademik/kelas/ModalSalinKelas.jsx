import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { useQuery } from "@tanstack/react-query";
import api from "../../../../lib/axios";
import { useAuth } from "../../../../contexts/AuthContext";
import { tingkatSekolah } from "@/shared/kurikulum/tingkatSekolah";
import { usePratinjauSalinKelas, useSalinKelas } from "@/hooks/api/useKelas";

const inputCls =
  "w-full px-3 py-2 bg-[#f2f4f3] border border-[#bfc9c4]/40 rounded-xl text-sm text-[#191c1c] outline-none focus:ring-2 focus:ring-[#7c3aed]/30";
const labelCls =
  "block text-xs font-semibold text-[#3f4945] mb-1.5 uppercase tracking-wide";

export default function ModalSalinKelas({ open, onClose }) {
  const { school } = useAuth();
  const TINGKAT = tingkatSekolah(school?.jenjang);

  const [asal, setAsal] = useState("");
  const [tujuan, setTujuan] = useState("");
  const [mode, setMode] = useState("naik");
  const [hasil, setHasil] = useState(null);
  const [baris, setBaris] = useState([]);

  const { data: taList } = useQuery({
    queryKey: ["kelas-tahun-ajaran-dropdown"],
    queryFn: () =>
      api
        .get("/operator/master-data/kelas/tahun-ajaran")
        .then((r) => r.data.data),
    enabled: open,
  });

  const pratinjau = usePratinjauSalinKelas();
  const salin = useSalinKelas();

  useEffect(() => {
    if (open) {
      setAsal("");
      setTujuan("");
      setMode("naik");
      setHasil(null);
      setBaris([]);
    }
  }, [open]);

  // Ganti pilihan → pratinjau lama tidak berlaku lagi
  useEffect(() => {
    setHasil(null);
    setBaris([]);
  }, [asal, tujuan, mode]);

  if (!open) return null;

  const lihat = () =>
    pratinjau.mutate(
      {
        tahun_ajaran_asal_ulid: asal,
        tahun_ajaran_tujuan_ulid: tujuan,
        mode_tingkat: mode,
      },
      {
        onSuccess: (res) => {
          setHasil(res.data);
          setBaris(
            res.data.disalin.map((d) => ({
              kelas_id: d.kelas_id,
              pilih: true,
              nama: d.nama_tujuan,
              tingkat: String(d.tingkat_tujuan),
              info: d,
            })),
          );
        },
      },
    );

  const jalankan = () =>
    salin.mutate(
      {
        tahun_ajaran_asal_ulid: asal,
        tahun_ajaran_tujuan_ulid: tujuan,
        mode_tingkat: mode,
        items: baris
          .filter((b) => b.pilih)
          .map((b) => ({
            kelas_id: b.kelas_id,
            tingkat: Number(b.tingkat),
            nama_kelas: b.nama,
          })),
      },
      { onSuccess: onClose },
    );

  const setBarisField = (id, patch) =>
    setBaris((rows) =>
      rows.map((r) => (r.kelas_id === id ? { ...r, ...patch } : r)),
    );

  const dipilih = baris.filter((b) => b.pilih).length;
  const tujuanOpts = (taList ?? []).filter((t) => t.ulid !== asal);
  const asalOpts = (taList ?? []).filter((t) => t.ulid !== tujuan);

  return createPortal(
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4"
      onClick={onClose}
    >
      <div
        className="bg-white rounded-[1.5rem] shadow-2xl w-full max-w-3xl overflow-hidden flex flex-col max-h-[90vh] border border-[#bfc9c4]/30"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between px-6 py-4 border-b border-[#bfc9c4]/30 bg-[#f2f4f3]">
          <div>
            <h3 className="text-base font-bold text-[#1e1b4b]">
              Salin Kelas dari Tahun Ajaran Lain
            </h3>
            <p className="text-xs text-[#707975]">
              Kelas disalin tanpa wali kelas dan tanpa siswa. Penempatan siswa
              tetap lewat Naik Kelas.
            </p>
          </div>
          <button
            onClick={onClose}
            className="w-8 h-8 rounded-lg hover:bg-[#eceeed] flex items-center justify-center"
          >
            <span className="material-symbols-outlined text-[20px]">close</span>
          </button>
        </div>

        <div className="px-6 py-5 space-y-5 overflow-y-auto flex-1">
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label className={labelCls}>Salin dari</label>
              <select
                className={inputCls}
                value={asal}
                onChange={(e) => setAsal(e.target.value)}
              >
                <option value="">— Pilih tahun ajaran —</option>
                {asalOpts.map((t) => (
                  <option key={t.ulid} value={t.ulid}>
                    {t.tahun}
                    {t.is_active ? " (aktif)" : ""}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className={labelCls}>Ke tahun ajaran</label>
              <select
                className={inputCls}
                value={tujuan}
                onChange={(e) => setTujuan(e.target.value)}
              >
                <option value="">— Pilih tahun ajaran —</option>
                {tujuanOpts.map((t) => (
                  <option key={t.ulid} value={t.ulid}>
                    {t.tahun}
                    {t.is_active ? " (aktif)" : ""}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className={labelCls}>Tingkat</label>
              <select
                className={inputCls}
                value={mode}
                onChange={(e) => setMode(e.target.value)}
              >
                <option value="naik">Naik 1 tingkat (default)</option>
                <option value="tetap">Tetap (salin apa adanya)</option>
              </select>
            </div>
          </div>

          <button
            onClick={lihat}
            disabled={!asal || !tujuan || pratinjau.isPending}
            className="px-5 py-2.5 rounded-xl text-white text-sm font-semibold disabled:opacity-50"
            style={{ background: "#7c3aed" }}
          >
            {pratinjau.isPending ? "Memuat..." : "Lihat Pratinjau"}
          </button>

          {hasil && (
            <>
              <div>
                <p className={labelCls}>
                  Akan disalin ({dipilih} dari {baris.length})
                </p>
                {baris.length === 0 ? (
                  <p className="text-sm text-[#707975]">
                    Tidak ada kelas yang bisa disalin.
                  </p>
                ) : (
                  <div className="space-y-2">
                    {baris.map((b) => (
                      <div
                        key={b.kelas_id}
                        className="grid grid-cols-[auto_1fr_1fr_110px] items-center gap-3 p-3 rounded-xl border border-[#bfc9c4]/30"
                      >
                        <input
                          type="checkbox"
                          checked={b.pilih}
                          onChange={(e) =>
                            setBarisField(b.kelas_id, {
                              pilih: e.target.checked,
                            })
                          }
                        />
                        <div className="text-xs text-[#3f4945]">
                          <div className="font-semibold">
                            {b.info.nama_asal} (tingkat {b.info.tingkat_asal})
                          </div>
                          <div className="text-[#707975]">
                            {b.info.kurikulum}
                            {b.info.program ? ` · ${b.info.program}` : ""}
                          </div>
                        </div>
                        <input
                          className={inputCls}
                          value={b.nama}
                          onChange={(e) =>
                            setBarisField(b.kelas_id, { nama: e.target.value })
                          }
                        />
                        <select
                          className={inputCls}
                          value={b.tingkat}
                          onChange={(e) =>
                            setBarisField(b.kelas_id, {
                              tingkat: e.target.value,
                            })
                          }
                        >
                          {TINGKAT.map((t) => (
                            <option key={t} value={t}>
                              Tingkat {t}
                            </option>
                          ))}
                        </select>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              {hasil.dilewati.length > 0 && (
                <div>
                  <p className={labelCls}>Dilewati ({hasil.dilewati.length})</p>
                  <ul className="space-y-1.5">
                    {hasil.dilewati.map((d) => (
                      <li
                        key={d.kelas_id}
                        className="text-xs text-[#3f4945] p-2.5 rounded-lg bg-[#fff7ed] border border-[#fed7aa]"
                      >
                        <span className="font-semibold">{d.nama_kelas}</span> —{" "}
                        {d.alasan}
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </>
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
            onClick={jalankan}
            disabled={!hasil || dipilih === 0 || salin.isPending}
            className="flex-1 py-2.5 rounded-xl text-white text-sm font-semibold disabled:opacity-50"
            style={{ background: "#7c3aed" }}
          >
            {salin.isPending ? "Menyalin..." : `Salin ${dipilih} Kelas`}
          </button>
        </div>
      </div>
    </div>,
    document.body,
  );
}
