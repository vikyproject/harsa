import { api } from "./client";

export const riskAiApi = {
  // Pemeriksaan berbasis aturan: { overall, counts, signals: [{ key, severity, title, detail, tab, risk_ids }], ... }
  insights: (eventId) =>
    api
      .get(`/events/${eventId}/risks/insights`)
      .then((response) => response.data.data),

  // Kesiapan AI, sisa jatah, dan hasil tersimpan: { ready, model, quota, result }. Tidak memanggil Gemini.
  status: (eventId) =>
    api
      .get(`/events/${eventId}/risks/analysis`)
      .then((response) => response.data.data),

  // Menjalankan analisis. refresh = true memaksa analisis ulang dan memakai satu jatah.
  analyze: (eventId, refresh = false) =>
    api
      .post(
        `/events/${eventId}/risks/analysis`,
        refresh ? { refresh: true } : {},
        { timeout: 70000 },
      )
      .then((response) => response.data.data),
};
