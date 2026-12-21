import { api } from "./client";

export const financeApi = {
  summary: (eventId) =>
    api
      .get(`/events/${eventId}/financial-summary`)
      .then((response) => response.data.data),
  // Mengembalikan { data: [...], totals: { planned, spent } }
  budgets: (eventId) =>
    api.get(`/events/${eventId}/budgets`).then((response) => response.data),
  createBudget: (eventId, payload) =>
    api
      .post(`/events/${eventId}/budgets`, payload)
      .then((response) => response.data.data),
  updateBudget: (id, payload) =>
    api.put(`/budgets/${id}`, payload).then((response) => response.data.data),
  removeBudget: (id) => api.delete(`/budgets/${id}`),
};

export const transactionsApi = {
  // Mengembalikan { data: [...], meta: {...}, abilities: { manage_finance, approve, view_logs } }
  list: (eventId, params) =>
    api
      .get(`/events/${eventId}/transactions`, { params })
      .then((response) => response.data),
  create: (eventId, payload) =>
    api
      .post(`/events/${eventId}/transactions`, payload)
      .then((response) => response.data.data),
  update: (id, payload) =>
    api
      .put(`/transactions/${id}`, payload)
      .then((response) => response.data.data),
  remove: (id) => api.delete(`/transactions/${id}`),
  setStatus: (id, status, note) =>
    api
      .patch(`/transactions/${id}/status`, { status, note: note || undefined })
      .then((response) => response.data.data),
  logs: (id) =>
    api.get(`/transactions/${id}/logs`).then((response) => response.data.data),

  // Bukti transaksi
  uploadProof: (id, file) => {
    const form = new FormData();
    form.append("file", file);
    return api
      .post(`/transactions/${id}/proof`, form)
      .then((response) => response.data.data);
  },
  linkProof: (id, documentId) =>
    api
      .put(`/transactions/${id}/proof`, { document_id: documentId })
      .then((response) => response.data.data),
  removeProof: (id) =>
    api
      .delete(`/transactions/${id}/proof`)
      .then((response) => response.data.data),
};
