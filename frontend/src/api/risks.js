import { api } from "./client";

export const risksApi = {
  // Mengembalikan { data: [...], meta: {...}, summary: {...}, abilities: { manage } }
  list: (eventId, params) =>
    api
      .get(`/events/${eventId}/risks`, { params })
      .then((response) => response.data),
  create: (eventId, payload) =>
    api
      .post(`/events/${eventId}/risks`, payload)
      .then((response) => response.data.data),
  update: (id, payload) =>
    api.put(`/risks/${id}`, payload).then((response) => response.data.data),
  remove: (id) => api.delete(`/risks/${id}`),
};
