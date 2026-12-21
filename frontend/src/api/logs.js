import { api } from "./client";

function clean(params) {
  return Object.fromEntries(
    Object.entries(params).filter(
      ([, value]) => value !== "" && value !== null && value !== undefined,
    ),
  );
}

export const logsApi = {
  // Mengembalikan { data: [...], meta: {...}, summary: {...} }
  list: (params) =>
    api
      .get("/logs", { params: clean(params) })
      .then((response) => response.data),

  // { categories: [{ value, label }], actions: [{ value, label }], actors: [{ user_id, name }] }
  filters: () =>
    api.get("/logs/filters").then((response) => response.data.data),

  // Alamat ekspor CSV dengan filter yang sama (diunduh lewat downloadFile, yang membawa token)
  exportUrl: (params) => {
    const query = new URLSearchParams(clean(params)).toString();

    return query ? `/logs/export?${query}` : "/logs/export";
  },
};
