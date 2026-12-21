import { api } from "./client";

export const documentsApi = {
  // Mengembalikan { data: [...], meta: {...}, summary: {...}, categories: [...] }
  list: (params) =>
    api.get("/documents", { params }).then((response) => response.data),
  get: (id) =>
    api.get(`/documents/${id}`).then((response) => response.data.data),
  // payload berupa FormData (berkas atau materi tulis)
  create: (formData) =>
    api.post("/documents", formData).then((response) => response.data.data),
  update: (id, payload) =>
    api.put(`/documents/${id}`, payload).then((response) => response.data.data),
  remove: (id) => api.delete(`/documents/${id}`),
  versions: (id) =>
    api.get(`/documents/${id}/versions`).then((response) => response.data.data),
  uploadVersion: (id, file) => {
    const form = new FormData();
    form.append("file", file);
    return api
      .post(`/documents/${id}/versions`, form)
      .then((response) => response.data.data);
  },
};

export const documentUrls = {
  download: (id) => `/documents/${id}/download`,
  version: (id, versionId) => `/documents/${id}/versions/${versionId}/download`,
};
