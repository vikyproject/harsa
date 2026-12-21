import { api } from "./client";

export const eventsApi = {
  // Mengembalikan { data: [...], meta: {...}, status_counts: {...} }
  list: (params) =>
    api.get("/events", { params }).then((response) => response.data),
  get: (id) => api.get(`/events/${id}`).then((response) => response.data.data),
  create: (payload) =>
    api.post("/events", payload).then((response) => response.data.data),
  update: (id, payload) =>
    api.put(`/events/${id}`, payload).then((response) => response.data.data),
  setStatus: (id, status) =>
    api
      .patch(`/events/${id}/status`, { status })
      .then((response) => response.data.data),
  remove: (id) => api.delete(`/events/${id}`),
};
