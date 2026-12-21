import { api } from "./client";

export const analyticsApi = {
  // { scope, events, upcoming, finance, sponsors, risks, live_matches, generated_at }
  dashboard: () => api.get("/dashboard").then((response) => response.data.data),

  // Lintas event. year opsional.
  overview: (year) =>
    api
      .get("/analytics/overview", { params: { year: year || undefined } })
      .then((response) => response.data.data),

  // Satu event
  event: (eventId) =>
    api
      .get(`/analytics/events/${eventId}`)
      .then((response) => response.data.data),
};
