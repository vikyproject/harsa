import { api } from "./client";

export const notificationsApi = {
  // { items: [{ key, type, severity, title, detail, event, count, link, signature }], total, generated_at }
  list: () => api.get("/notifications").then((response) => response.data.data),
};
