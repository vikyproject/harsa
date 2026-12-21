import { api } from "./client";

export const sponsorsApi = {
  // Mengembalikan { data: [...], meta: {...} }. Parameter: q, deal, sort, page, per_page
  list: (params) =>
    api.get("/sponsors", { params }).then((response) => response.data),
  get: (id) =>
    api.get(`/sponsors/${id}`).then((response) => response.data.data),
  create: (payload) =>
    api.post("/sponsors", payload).then((response) => response.data.data),
  update: (id, payload) =>
    api.put(`/sponsors/${id}`, payload).then((response) => response.data.data),
  remove: (id) => api.delete(`/sponsors/${id}`),
};

export const sponsorshipsApi = {
  // Mengembalikan { data: [...], summary: { total, status_counts, deal_total_value } }
  listByEvent: (eventId) =>
    api
      .get(`/events/${eventId}/sponsorships`)
      .then((response) => response.data),
  create: (eventId, payload) =>
    api
      .post(`/events/${eventId}/sponsorships`, payload)
      .then((response) => response.data.data),
  update: (id, payload) =>
    api
      .put(`/sponsorships/${id}`, payload)
      .then((response) => response.data.data),
  remove: (id) => api.delete(`/sponsorships/${id}`),
};
