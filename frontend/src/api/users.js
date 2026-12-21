import { api } from "./client";

export const usersApi = {
  // Mengembalikan { data: [...], meta: { current_page, last_page, from, to, total, ... } }
  list: (params) =>
    api.get("/users", { params }).then((response) => response.data),
  create: (payload) =>
    api.post("/users", payload).then((response) => response.data.data),
  update: (id, payload) =>
    api.put(`/users/${id}`, payload).then((response) => response.data.data),
  setStatus: (id, isActive) =>
    api
      .patch(`/users/${id}/status`, { is_active: isActive })
      .then((response) => response.data.data),
  // Daftar ringkas pengguna aktif: [{ user_id, name, email }]
  options: () =>
    api.get("/users/options").then((response) => response.data.data),
};
