import { api } from "./client";

export const organizationApi = {
  get: () => api.get("/organization").then((response) => response.data.data),
  update: (payload) =>
    api.put("/organization", payload).then((response) => response.data.data),
  uploadLogo: (file) => {
    const form = new FormData();
    form.append("logo", file);
    return api
      .post("/organization/logo", form)
      .then((response) => response.data.data);
  },
};
