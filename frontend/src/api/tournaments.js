import { api } from "./client";

function importForm(file, preview) {
  const form = new FormData();
  form.append("file", file);
  if (preview) form.append("preview", "1");
  return form;
}

export const tournamentsApi = {
  // Mengembalikan { data: [...], summary: {...}, abilities: { manage } }
  listByEvent: (eventId) =>
    api.get(`/events/${eventId}/tournaments`).then((response) => response.data),
  get: (id) =>
    api.get(`/tournaments/${id}`).then((response) => response.data.data),
  create: (eventId, payload) =>
    api
      .post(`/events/${eventId}/tournaments`, payload)
      .then((response) => response.data.data),
  update: (id, payload) =>
    api
      .put(`/tournaments/${id}`, payload)
      .then((response) => response.data.data),
  remove: (id) => api.delete(`/tournaments/${id}`),

  // Tim
  createTeam: (tournamentId, payload) =>
    api
      .post(`/tournaments/${tournamentId}/teams`, payload)
      .then((response) => response.data.data),
  updateTeam: (id, payload) =>
    api.put(`/teams/${id}`, payload).then((response) => response.data.data),
  removeTeam: (id) => api.delete(`/teams/${id}`),

  // Impor tim dari Excel. Pratinjau hanya memeriksa; impor menyimpan bila semua baris valid.
  teamsTemplateUrl: (tournamentId) =>
    `/tournaments/${tournamentId}/teams/template`,
  previewTeamsImport: (tournamentId, file) =>
    api
      .post(`/tournaments/${tournamentId}/teams/import`, importForm(file, true))
      .then((response) => response.data.data),
  importTeams: (tournamentId, file) =>
    api
      .post(
        `/tournaments/${tournamentId}/teams/import`,
        importForm(file, false),
      )
      .then((response) => response.data.data),

  // Bagan: { tournament, bracket_generated, has_played, rounds, champion, abilities }
  bracket: (id) =>
    api
      .get(`/tournaments/${id}/bracket`)
      .then((response) => response.data.data),
  generate: (id, mode) =>
    api
      .post(`/tournaments/${id}/bracket`, mode ? { mode } : {})
      .then((response) => response.data.data),
  reset: (id, confirm = false) =>
    api
      .delete(`/tournaments/${id}/bracket`, {
        data: confirm ? { confirm: true } : {},
      })
      .then((response) => response.data.data),

  // Pertandingan
  setMatchStatus: (matchId, status) =>
    api
      .patch(`/matches/${matchId}/status`, { status })
      .then((response) => response.data.data),
  setResult: (matchId, scoreA, scoreB) =>
    api
      .put(`/matches/${matchId}/result`, { score_a: scoreA, score_b: scoreB })
      .then((response) => response.data.data),
  setSchedule: (matchId, scheduledAt) =>
    api
      .put(`/matches/${matchId}/schedule`, { scheduled_at: scheduledAt })
      .then((response) => response.data.data),
};
