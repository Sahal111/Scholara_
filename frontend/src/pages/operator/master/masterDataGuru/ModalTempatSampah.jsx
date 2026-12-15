import { createPortal } from "react-dom";
import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import toast from "react-hot-toast";
import api from "../../../../lib/axios";
import { useAuth } from "../../../../contexts/AuthContext";

export default function ModalTempatSampah({ open, onClose }) {
  const queryClient = useQueryClient();
  const { hasPermission } = useAuth();
  const canRestore = hasPermission("master_data.guru.update");
  const canForce = hasPermission("master_data.guru.delete");

  const { data: rows = [], isLoading } = useQuery({
    queryKey: ["master-guru-trash"],
    queryFn: () =>
      api
        .get("/operator/master-data/guru/trash", { params: { per_page: 50 } })
        .then((r) => {
          const d = r.data.data;
          return Array.isArray(d) ? d : (d?.data ?? []);
        }),
    enabled: open,
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ["master-guru-trash"] });
    queryClient.invalidateQueries({ queryKey: ["master-guru"] });
  };

  const pulihkan = useMutation({
    mutationFn: (ulid) =>
      api.patch(`/operator/master-data/guru/${ulid}/restore`),
    onSuccess: () => {
      toast.success("Guru berhasil dipulihkan.");
      refresh();
    },
    onError: (e) =>
      toast.error(e.response?.data?.message ?? "Gagal memulihkan."),
  });

  const hapusPermanen = useMutation({
    mutationFn: (ulid) =>
      api.delete(`/operator/master-data/guru/${ulid}/force-delete`),
    onSuccess: () => {
      toast.success("Guru dihapus permanen.");
      refresh();
    },
    onError: (e) =>
      toast.error(e.response?.data?.message ?? "Gagal menghapus permanen."),
  });

  if (!open) return null;

  return createPortal(
    <div
      className="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4"
      onClick={onClose}
    >
      <div
        className="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between px-6 py-4 border-b border-outline-variant/30">
          <div>
            <h3 className="font-bold text-lg">Tempat Sampah Guru</h3>
            <p className="text-sm text-on-surface-variant">
              Guru yang dihapus bisa dipulihkan.
            </p>
          </div>
          <button
            onClick={onClose}
            className="p-1.5 rounded-lg hover:bg-surface-variant"
          >
            <span className="material-symbols-outlined">close</span>
          </button>
        </div>

        <div className="overflow-y-auto p-4 space-y-2">
          {isLoading && <p className="text-center text-sm py-8">Memuat…</p>}
          {!isLoading && rows.length === 0 && (
            <p className="text-center text-sm text-on-surface-variant py-8">
              Tempat sampah kosong.
            </p>
          )}
          {rows.map((g) => (
            <div
              key={g.ulid}
              className="flex items-center justify-between gap-3 p-3 rounded-xl border border-outline-variant/30"
            >
              <div className="min-w-0">
                <p className="font-semibold truncate">{g.nama}</p>
                <p className="text-xs text-on-surface-variant">
                  {g.nuptk
                    ? `NUPTK: ${g.nuptk}`
                    : g.nip
                      ? `NIP: ${g.nip}`
                      : "—"}
                  {g.deleted_at &&
                    ` · dihapus ${new Date(g.deleted_at).toLocaleDateString("id-ID")}`}
                </p>
              </div>
              <div className="flex gap-2 shrink-0">
                {canRestore && (
                  <button
                    onClick={() => pulihkan.mutate(g.ulid)}
                    disabled={pulihkan.isPending}
                    className="px-3 py-1.5 rounded-lg bg-primary text-on-primary text-sm font-semibold disabled:opacity-60"
                  >
                    Pulihkan
                  </button>
                )}
                {canForce && (
                  <button
                    onClick={() => {
                      if (
                        window.confirm(
                          `Hapus permanen ${g.nama}? Tindakan ini tidak bisa dibatalkan.`,
                        )
                      )
                        hapusPermanen.mutate(g.ulid);
                    }}
                    disabled={hapusPermanen.isPending}
                    className="px-3 py-1.5 rounded-lg border border-red-300 text-red-600 text-sm font-semibold disabled:opacity-60"
                  >
                    Hapus Permanen
                  </button>
                )}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>,
    document.body,
  );
}
