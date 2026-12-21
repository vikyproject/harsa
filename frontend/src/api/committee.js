import { api } from "./client";

export const committeeApi = {
  // Mengembalikan { data: [...], meta: {...}, divisions: [...] }
  list: (eventId, params) =>
    api
      .get(`/events/${eventId}/committee`, { params })
      .then((response) => response.data),
  add: (eventId, payload) =>
    api
      .post(`/events/${eventId}/committee`, payload)
      .then((response) => response.data.data),
  update: (eventId, memberId, payload) =>
    api
      .put(`/events/${eventId}/committee/${memberId}`, payload)
      .then((response) => response.data.data),
  remove: (eventId, memberId) =>
    api.delete(`/events/${eventId}/committee/${memberId}`),
};
