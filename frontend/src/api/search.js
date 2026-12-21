import { api } from "./client";

export const searchApi = {
  // { query, events: { total, items }, documents: { total, items }, committee: { total, items } }
  search: (q) =>
    api
      .get("/search", { params: { q } })
      .then((response) => response.data.data),
};
