import { api } from "./client";

export const knowledgeApi = {
  // { ai_ready, auto_index, eligible_documents, indexed_documents, pending_documents, failed_documents,
  //   quota?: { used, limit, reset_time } (hanya Admin) }
  status: () =>
    api.get("/knowledge/status").then((response) => response.data.data),

  // payload: { question, history?: [{ role, text }], event_id? }
  // Mengembalikan { answer, found, sources: [...], meta: {...} }
  ask: (payload) =>
    api.post("/knowledge/ask", payload).then((response) => response.data.data),

  // Indeks atau indeks ulang satu dokumen (Admin dan sekretaris). Mengembalikan dokumen dengan status terbaru.
  indexDocument: (id) =>
    api.post(`/documents/${id}/index`).then((response) => response.data.data),

  // Mengantrekan semua dokumen yang belum atau gagal diindeks (Admin). Mengembalikan { queued }.
  indexAll: () =>
    api.post("/documents/index-all").then((response) => response.data.data),
};
