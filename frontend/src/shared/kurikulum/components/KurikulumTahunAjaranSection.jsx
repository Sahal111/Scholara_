import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { useTahunAjaranList } from "@/hooks/api/useTahunAjaran";
import { BookOpen } from "lucide-react";
import Modal from "@/components/ui/Modal";
import { useAuth } from "@/contexts/AuthContext";
import {
  useDaftarkanKurikulumKeTahunAjaran,
  useKurikulumDropdown,
  useKurikulumUntukTahunAjaran,
  usePratinjauSalinImplementasi,
  useSalinImplementasi,
} from "@/hooks/api/useKurikulum";
import ImplementasiStatusBadge from "./ImplementasiStatusBadge";
import { tingkatSekolah } from "../tingkatSekolah";

const TINGKAT_JENJANG = {
  dasar: [1, 2, 3, 4, 5, 6],
  menengah_pertama: [7, 8, 9],
  menengah_atas: [10, 11, 12],
};

const JENIS_LABEL = {
  nasional: "Nasional",
  internasional: "Internasional",
  custom: "Custom",
};

function labelTingkat(tingkat) {
  return Array.isArray(tingkat) && tingkat.length > 0
    ? `Kelas ${tingkat.join(", ")}`
    : "Semua tingkat";
}

/**
 * Isi modal "Daftarkan Kurikulum".
 * Dipisah menjadi komponen sendiri supaya data dropdown baru diambil saat modal dibuka.
 */
function FormDaftarkan({ tahunAjaranUlid, sudahTerdaftar, onClose }) {
  const { data: res, isLoading } = useKurikulumDropdown();
    const daftarkan = useDaftarkanKurikulumKeTahunAjaran();
  const { school } = useAuth();
  const TINGKAT = tingkatSekolah(school?.jenjang);
  const { user } = useAuth();
  // const TINGKAT = Array.from({ length: 12 }, (_, i) => i + 1);

  const [kurikulumUlid, setKurikulumUlid] = useState("");
  const [tingkat, setTingkat] = useState([]);

  const pilihan = (res?.data ?? []).filter((k) => !sudahTerdaftar.has(k.ulid));

  const toggleTingkat = (t) =>
    setTingkat((prev) =>
      prev.includes(t) ? prev.filter((x) => x !== t) : [...prev, t],
    );

  const kirim = () => {
    daftarkan.mutate(
      {
        kurikulum_ulid: kurikulumUlid,
        tahun_ajaran_ulid: tahunAjaranUlid,
        ...(tingkat.length > 0
          ? { tingkat_kelas: [...tingkat].sort((a, b) => a - b) }
          : {}),
      },
      { onSuccess: onClose },
    );
  };

  return (
    <div className="space-y-5">
      <div className="space-y-1.5">
        <label className="text-sm font-medium text-gray-700">Kurikulum</label>
        <select
          value={kurikulumUlid}
          onChange={(e) => setKurikulumUlid(e.target.value)}
          disabled={isLoading}
          className="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600/30"
        >
          <option value="">
            {isLoading ? "Memuat..." : "Pilih kurikulum"}
          </option>
          {[
            ["Bawaan Scholara", pilihan.filter((k) => k.is_platform)],
            ["Milik Sekolah", pilihan.filter((k) => !k.is_platform)],
          ].map(
            ([judul, daftar]) =>
              daftar.length > 0 && (
                <optgroup key={judul} label={judul}>
                  {daftar.map((k) => (
                    <option key={k.ulid} value={k.ulid}>
                      {k.nama} ({k.kode}) · {k.tahun_berlaku}
                    </option>
                  ))}
                </optgroup>
              ),
          )}
        </select>
        {!isLoading && pilihan.length === 0 && (
          <p className="text-xs text-gray-400">
            {(res?.data ?? []).length === 0
              ? "Belum ada kurikulum aktif. Hubungi admin platform, atau buat kurikulum sekolah di menu Kurikulum."
              : "Semua kurikulum yang tersedia sudah terdaftar di tahun ajaran ini."}
          </p>
        )}
      </div>

      <div className="space-y-1.5">
        <label className="text-sm font-medium text-gray-700">
          Tingkat kelas <span className="text-gray-400">(opsional)</span>
        </label>
        <div className="flex flex-wrap gap-2">
          {TINGKAT.map((t) => {
            const aktif = tingkat.includes(t);
            return (
              <button
                key={t}
                type="button"
                onClick={() => toggleTingkat(t)}
                className={`w-9 h-9 rounded-lg text-sm font-medium border transition-colors ${
                  aktif
                    ? "bg-emerald-700 text-white border-emerald-700"
                    : "bg-white text-gray-600 border-gray-200 hover:border-emerald-300"
                }`}
              >
                {t}
              </button>
            );
          })}
        </div>
        <p className="text-xs text-gray-400">
          Kosongkan untuk memberlakukan ke semua tingkat sekolah (Kelas{" "}
          {TINGKAT[0]}–{TINGKAT[TINGKAT.length - 1]}).
        </p>
      </div>

      <div className="flex justify-end gap-2 pt-1">
        <button
          type="button"
          onClick={onClose}
          disabled={daftarkan.isPending}
          className="px-4 py-2 rounded-xl text-sm font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 disabled:opacity-50"
        >
          Batal
        </button>
        <button
          type="button"
          onClick={kirim}
          disabled={!kurikulumUlid || daftarkan.isPending}
          className="px-4 py-2 rounded-xl text-sm font-medium bg-emerald-700 text-white hover:bg-emerald-800 disabled:opacity-50"
        >
          {daftarkan.isPending ? "Mendaftarkan..." : "Daftarkan"}
        </button>
      </div>
    </div>
  );
}

/**
 * Modal "Daftarkan Kurikulum" yang memilih tahun ajaran sendiri.
 * Dipakai di halaman Kurikulum (tab Implementasi); halaman detail tahun ajaran
 * tetap memakai FormDaftarkan langsung dengan tahun ajaran yang sudah pasti.
 */
export function ModalDaftarkanKurikulum({ isOpen, onClose }) {
  const { data: taRes } = useTahunAjaranList();
  const tahunList = taRes?.data ?? [];
    const [tahunUlid, setTahunUlid] = useState(null); // null = belum memilih → pakai tahun ajaran aktif
    const aktifUlid = tahunList.find((t) => t.status === "active")?.ulid ?? "";
    const tahunPilih = tahunUlid ?? aktifUlid;
    const { data: terdaftarRes } = useKurikulumUntukTahunAjaran(tahunPilih);
  const sudahTerdaftar = new Set((terdaftarRes?.data ?? []).map((r) => r.ulid));

    const tutup = () => {
      setTahunUlid(null);
      onClose();
    };

  return (
    <Modal
      isOpen={isOpen}
      onClose={tutup}
      title="Daftarkan Kurikulum"
      size="md"
    >
      <div className="space-y-5">
        <div className="space-y-1.5">
          <label className="text-sm font-medium text-gray-700">
            Tahun ajaran
          </label>
          <select
            value={tahunPilih}
            onChange={(e) => setTahunUlid(e.target.value)}
            className="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600/30"
          >
            <option value="">Pilih tahun ajaran</option>
            {tahunList.map((t) => (
              <option key={t.ulid} value={t.ulid}>
                {t.tahun}
                {t.status === "active" ? " ● Tahun ajaran aktif" : ""}
              </option>
            ))}
          </select>
        </div>

        {tahunPilih && (
          <FormDaftarkan
            key={tahunPilih}
            tahunAjaranUlid={tahunPilih}
            sudahTerdaftar={sudahTerdaftar}
            onClose={tutup}
          />
        )}
      </div>
    </Modal>
  );
}

/**
 * Isi modal "Salin dari Tahun Ajaran Lain".
 * Alur: pilih TA asal → pratinjau (dry_run) → centang → salin sebagai Draft.
 */
function FormSalin({ tahunAjaranUlid, onClose }) {
  const { data: taRes } = useTahunAjaranList({ per_page: 50 });
  const daftarTA = (taRes?.data ?? []).filter(
    (t) => t.ulid !== tahunAjaranUlid,
  );

  const [asalUlid, setAsalUlid] = useState("");
  const [pratinjau, setPratinjau] = useState(null);
  const [dipilih, setDipilih] = useState([]);

  const pratinjauMut = usePratinjauSalinImplementasi();
  const salinMut = useSalinImplementasi();

  const lihat = () =>
    pratinjauMut.mutate(
      {
        tahun_ajaran_asal_ulid: asalUlid,
        tahun_ajaran_tujuan_ulid: tahunAjaranUlid,
        dry_run: true,
      },
      {
        onSuccess: (res) => {
          const d = res.data?.data;
          setPratinjau(d);
          setDipilih((d?.disalin ?? []).map((x) => x.implementasi_ulid));
        },
      },
    );

  const salin = () =>
    salinMut.mutate(
      {
        tahun_ajaran_asal_ulid: asalUlid,
        tahun_ajaran_tujuan_ulid: tahunAjaranUlid,
        implementasi_ulids: dipilih,
      },
      { onSuccess: onClose },
    );

  const toggle = (ulid) =>
    setDipilih((prev) =>
      prev.includes(ulid) ? prev.filter((x) => x !== ulid) : [...prev, ulid],
    );

  return (
    <div className="space-y-4">
      <div>
        <label className="block text-sm font-medium text-gray-700 mb-1">
          Salin dari tahun ajaran
        </label>
        <select
          value={asalUlid}
          onChange={(e) => {
            setAsalUlid(e.target.value);
            setPratinjau(null);
          }}
          className="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm"
        >
          <option value="">-- Pilih tahun ajaran asal --</option>
          {daftarTA.map((t) => (
            <option key={t.ulid} value={t.ulid}>
              {t.tahun}
            </option>
          ))}
        </select>
      </div>

      {!pratinjau && (
        <button
          type="button"
          onClick={lihat}
          disabled={!asalUlid || pratinjauMut.isPending}
          className="px-4 py-2 rounded-xl text-sm font-medium bg-emerald-700 text-white hover:bg-emerald-800 disabled:opacity-50"
        >
          {pratinjauMut.isPending ? "Memuat..." : "Lihat Pratinjau"}
        </button>
      )}

      {pratinjau && (
        <div className="space-y-3">
          <p className="text-sm text-gray-600">
            Dari <b>{pratinjau.tahun_ajaran_asal}</b> ke{" "}
            <b>{pratinjau.tahun_ajaran_tujuan}</b>. Hasil salinan berstatus
            Draft dan tetap perlu diajukan &amp; disetujui.
          </p>

          {pratinjau.disalin.length === 0 ? (
            <p className="text-sm text-gray-400 italic">
              Tidak ada kurikulum yang bisa disalin.
            </p>
          ) : (
            <ul className="divide-y divide-gray-100 border border-gray-100 rounded-xl">
              {pratinjau.disalin.map((x) => (
                <li key={x.implementasi_ulid} className="flex gap-3 p-3">
                  <input
                    type="checkbox"
                    className="mt-1"
                    checked={dipilih.includes(x.implementasi_ulid)}
                    onChange={() => toggle(x.implementasi_ulid)}
                  />
                  <div className="text-sm">
                    <p className="font-medium text-gray-900">{x.kurikulum}</p>
                    <p className="text-gray-500">
                      {labelTingkat(x.tingkat_kelas)} · {x.jumlah_struktur} baris
                      struktur
                      {x.struktur_dilewati > 0 &&
                        ` (${x.struktur_dilewati} dilewati: mapel nonaktif)`}
                    </p>
                  </div>
                </li>
              ))}
            </ul>
          )}

          {pratinjau.dilewati.length > 0 && (
            <div className="text-sm">
              <p className="font-medium text-amber-700 mb-1">Dilewati</p>
              <ul className="space-y-1 text-gray-600">
                {pratinjau.dilewati.map((x) => (
                  <li key={x.implementasi_ulid}>
                    {x.kurikulum} — {x.alasan}
                  </li>
                ))}
              </ul>
            </div>
          )}

          <div className="flex gap-2 pt-2">
            <button
              type="button"
              onClick={onClose}
              className="flex-1 px-4 py-2 rounded-xl text-sm border border-gray-200 text-gray-700 hover:bg-gray-50"
            >
              Batal
            </button>
            <button
              type="button"
              onClick={salin}
              disabled={dipilih.length === 0 || salinMut.isPending}
              className="flex-1 px-4 py-2 rounded-xl text-sm font-medium bg-emerald-700 text-white hover:bg-emerald-800 disabled:opacity-50"
            >
              {salinMut.isPending
                ? "Menyalin..."
                : `Salin ${dipilih.length} Kurikulum`}
            </button>
          </div>
        </div>
      )}
    </div>
  );
}

/**
 * Bagian "Kurikulum" pada halaman detail Tahun Ajaran.
 * Menampilkan implementasi kurikulum beserta status workflow-nya, dan menjadi
 * pintu masuk ke halaman workflow (setujui / aktifkan / dst).
 *
 * Props:
 *   tahunAjaranUlid : ULID tahun ajaran
 *   detailPath      : prefix route halaman workflow, mis. "/wakasek/kurikulum/implementasi".
 *                     null = tanpa tombol "Buka" (role yang tidak punya halaman itu).
 */
export default function KurikulumTahunAjaranSection({
  tahunAjaranUlid,
  detailPath,
}) {
  const navigate = useNavigate();
  const { hasPermission } = useAuth();
  const canManage = hasPermission("master_data.kurikulum.manage");

    const [modalBuka, setModalBuka] = useState(false);
    const [modalSalin, setModalSalin] = useState(false);
  const { data: res, isLoading, isError } =
    useKurikulumUntukTahunAjaran(tahunAjaranUlid);

  const rows = res?.data ?? [];
  const sudahTerdaftar = new Set(rows.map((r) => r.ulid));

    return (
    <>
    <section className="mb-16 bg-white/70 backdrop-blur-xl rounded-[2.5rem] p-6 sm:p-10 border border-white/50 shadow-xl">
      <div className="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
          <h2 className="text-xl font-semibold text-gray-900 flex items-center gap-2">
            <BookOpen size={20} className="text-emerald-700" />
            Kurikulum
          </h2>
          <p className="text-sm text-gray-500 mt-1">
            Kurikulum yang berlaku pada tahun ajaran ini beserta status
            persetujuannya.
          </p>
        </div>

        {canManage && (
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => setModalSalin(true)}
              className="px-4 py-2 rounded-xl text-sm font-medium border border-emerald-700 text-emerald-800 hover:bg-emerald-50"
            >
              Salin dari TA Lain
            </button>
            <button
              type="button"
              onClick={() => setModalBuka(true)}
              className="px-4 py-2 rounded-xl text-sm font-medium bg-emerald-700 text-white hover:bg-emerald-800"
            >
              + Daftarkan Kurikulum
            </button>
          </div>
        )}
      </div>

      {isLoading ? (
        <p className="text-sm text-gray-500">Memuat kurikulum...</p>
      ) : isError ? (
        <p className="text-sm text-red-600">Gagal memuat daftar kurikulum.</p>
      ) : rows.length === 0 ? (
        <p className="text-sm text-gray-400 italic">
          Belum ada kurikulum terdaftar untuk tahun ajaran ini.
        </p>
      ) : (
        <ul className="divide-y divide-gray-100">
          {rows.map((row) => (
            <li
              key={row.implementasi_ulid}
              className="flex flex-wrap items-center justify-between gap-3 py-4"
            >
              <div className="min-w-0">
                <p className="font-medium text-gray-900 truncate">{row.nama}</p>
                <p className="text-sm text-gray-500">
                  {[row.kode, JENIS_LABEL[row.jenis] ?? row.jenis]
                    .filter(Boolean)
                    .join(" · ")}
                  {" · "}
                  {labelTingkat(row.tingkat_kelas)}
                </p>
              </div>

              <div className="flex items-center gap-3">
                <ImplementasiStatusBadge status={row.status} />
                {detailPath && (
                  <button
                    type="button"
                    onClick={() =>
                      navigate(`${detailPath}/${row.implementasi_ulid}`)
                    }
                    className="px-3 py-1.5 rounded-lg text-sm font-medium border border-gray-200 text-gray-700 hover:bg-gray-50"
                  >
                    Buka
                  </button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}

          </section>

    {/* Modal di LUAR <section>: backdrop-blur membuat `fixed` mengacu ke section, bukan layar */}
    <Modal
      isOpen={modalBuka}
      onClose={() => setModalBuka(false)}
      title="Daftarkan Kurikulum"
      size="md"
    >
      <FormDaftarkan
        tahunAjaranUlid={tahunAjaranUlid}
        sudahTerdaftar={sudahTerdaftar}
        onClose={() => setModalBuka(false)}
      />
    </Modal>

    <Modal
      isOpen={modalSalin}
      onClose={() => setModalSalin(false)}
      title="Salin Kurikulum dari Tahun Ajaran Lain"
      size="md"
    >
      {modalSalin && (
        <FormSalin
          tahunAjaranUlid={tahunAjaranUlid}
          onClose={() => setModalSalin(false)}
        />
      )}
    </Modal>
    </>
  );
}

