import { computed, ref } from "vue";
import { defineStore } from "pinia";
import { api, tokenStorage } from "@/api/client";
import { clearIdleActivity, markIdleActivity } from "@/utils/idle";

export const useAuthStore = defineStore("auth", () => {
  const token = ref(tokenStorage.get());
  const user = ref(null);

  const isLoggedIn = computed(() => !!token.value && !!user.value);
  const isAdmin = computed(() => user.value?.role === "admin");
  // Admin, atau ketua/koordinator di setidaknya satu event
  const canManageAnywhere = computed(
    () =>
      isAdmin.value ||
      (user.value?.memberships ?? []).some((m) =>
        ["ketua", "koordinator"].includes(m.position),
      ),
  );
  // Admin, atau sekretaris di setidaknya satu event (boleh mengunggah dokumen)
  const canUploadDocuments = computed(
    () =>
      isAdmin.value ||
      (user.value?.memberships ?? []).some((m) => m.position === "sekretaris"),
  );

  function clear() {
    token.value = null;
    user.value = null;
    tokenStorage.clear();
    clearIdleActivity();
  }

  async function login(email, password) {
    const { data } = await api.post("/auth/login", { email, password });
    token.value = data.data.token;
    tokenStorage.set(token.value);
    user.value = data.data.user;
    // Sesi baru selalu dimulai dari sekarang, bukan dari timestamp sesi lama.
    markIdleActivity();
  }

  async function fetchMe() {
    const { data } = await api.get("/auth/me");
    user.value = data.data;
  }

  async function logout() {
    try {
      await api.post("/auth/logout");
    } catch {
      // token mungkin sudah tidak berlaku; tetap bersihkan sisi klien
    }
    clear();
  }

  return {
    token,
    user,
    isLoggedIn,
    isAdmin,
    canManageAnywhere,
    canUploadDocuments,
    login,
    fetchMe,
    logout,
    clear,
  };
});
