import { ref } from "vue";
import { defineStore } from "pinia";
import { api } from "@/api/client";

export const useOrganizationStore = defineStore("organization", () => {
  const data = ref(null);

  function set(value) {
    data.value = value;
  }

  async function fetch() {
    try {
      const response = await api.get("/organization");
      data.value = response.data.data;
    } catch {
      // Sidebar tetap berfungsi tanpa data organisasi
    }
  }

  return { data, set, fetch };
});
