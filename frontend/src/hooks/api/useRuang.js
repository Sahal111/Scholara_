import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import api from "../../lib/axios";
import toast from "react-hot-toast";

const BASE = "/operator/master-data/ruang";

export const ruangKeys = {
  all: ["ruang"],
  list: (params) => [...ruangKeys.all, "list", params],
  dropdown: () => [...ruangKeys.all, "dropdown"],
  jenis: () => [...ruangKeys.all, "jenis"],
};

const pesanError = (err, fallback) => {
  const errors = err.response?.data?.errors;
  if (errors) return Object.values(errors)[0]?.[0] ?? fallback;
  return err.response?.data?.message ?? fallback;
};

export function useRuangList(params = {}) {
  return useQuery({
    queryKey: ruangKeys.list(params),
    queryFn: async () => {
      const { data } = await api.get(BASE, { params });
      return data;
    },
    placeholderData: (prev) => prev,
    staleTime: 30_000,
  });
}

/** Ruang aktif untuk dropdown (form kelas). */
export function useRuangDropdown(enabled = true) {
  return useQuery({
    queryKey: ruangKeys.dropdown(),
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/dropdown`);
      return data.data ?? [];
    },
    enabled,
    staleTime: 60_000,
  });
}

export function useRuangJenis() {
  return useQuery({
    queryKey: ruangKeys.jenis(),
    queryFn: async () => {
      const { data } = await api.get(`${BASE}/jenis`);
      return data.data ?? [];
    },
    staleTime: 10 * 60_000,
  });
}

export function useSimpanRuang() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ ulid, payload }) =>
      ulid ? api.put(`${BASE}/${ulid}`, payload) : api.post(BASE, payload),
    onSuccess: (_res, { ulid }) => {
      qc.invalidateQueries({ queryKey: ruangKeys.all });
      toast.success(ulid ? "Ruang diperbarui." : "Ruang ditambahkan.");
    },
    onError: (err) => toast.error(pesanError(err, "Gagal menyimpan ruang.")),
  });
}

export function useHapusRuang() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ulid) => api.delete(`${BASE}/${ulid}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ruangKeys.all });
      toast.success("Ruang dihapus.");
    },
    onError: (err) => toast.error(pesanError(err, "Gagal menghapus ruang.")),
  });
}
