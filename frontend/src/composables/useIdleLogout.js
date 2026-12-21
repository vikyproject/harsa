import { onBeforeUnmount, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import {
  IDLE_ACTIVITY_KEY,
  IDLE_LOGOUT_KEY,
  broadcastIdleLogout,
  markIdleActivity,
  readIdleActivity,
} from "@/utils/idle";

// Aktivitas pengguna yang dianggap "masih di depan layar".
const ACTIVITY_EVENTS = [
  "mousemove",
  "mousedown",
  "keydown",
  "touchstart",
  "scroll",
  "wheel",
];

const DEFAULT_IDLE_MINUTES = 30;
const DEFAULT_WARNING_SECONDS = 60;

function positiveNumber(value, fallback) {
  const number = Number(value);
  return Number.isFinite(number) && number > 0 ? number : fallback;
}

/**
 * Logout otomatis setelah tidak ada aktivitas.
 *
 * - Default: keluar setelah 30 menit tanpa aktivitas, dengan peringatan 1 menit.
 * - Aktivitas di tab lain ikut dihitung (lewat localStorage).
 * - Saat satu tab logout karena idle, tab lain ikut logout.
 * - Waktu aktivitas disimpan, jadi menutup tab lalu membukanya kembali setelah
 *   batas idle juga akan logout.
 *
 * Nilai bisa diubah lewat VITE_IDLE_TIMEOUT_MINUTES dan VITE_IDLE_WARNING_SECONDS.
 */
export function useIdleLogout(options = {}) {
  const router = useRouter();
  const auth = useAuthStore();

  const idleMinutes = positiveNumber(
    options.idleMinutes ?? import.meta.env.VITE_IDLE_TIMEOUT_MINUTES,
    DEFAULT_IDLE_MINUTES,
  );
  const warningSeconds = positiveNumber(
    options.warningSeconds ?? import.meta.env.VITE_IDLE_WARNING_SECONDS,
    DEFAULT_WARNING_SECONDS,
  );

  const idleMs = Math.max(1000, idleMinutes * 60_000);
  // Peringatan tidak boleh lebih lama dari setengah durasi idle.
  const warningMs = Math.min(
    Math.max(1000, warningSeconds * 1000),
    Math.floor(idleMs / 2),
  );

  const warningOpen = ref(false);
  const secondsLeft = ref(0);

  let lastActivityAt = Date.now();
  let lastActivityWrite = 0;
  let timer = null;
  let loggingOut = false;

  function writeActivity(value) {
    // Tulis paling sering sekali per detik agar mousemove tidak membebani localStorage.
    const now = Date.now();
    if (now - lastActivityWrite < 1000) return;
    lastActivityWrite = now;
    markIdleActivity(value);
  }

  function markActive(event) {
    if (loggingOut) return;
    // Jangan tutup modal peringatan saat pengguna berinteraksi dengan modal itu sendiri.
    if (event?.target?.closest?.("[data-idle-warning]")) return;

    lastActivityAt = Date.now();
    writeActivity(lastActivityAt);

    if (warningOpen.value) {
      warningOpen.value = false;
      secondsLeft.value = 0;
    }
  }

  function applySharedActivity(shared) {
    if (!Number.isFinite(shared) || shared <= lastActivityAt) return;

    lastActivityAt = shared;
    if (warningOpen.value) {
      warningOpen.value = false;
      secondsLeft.value = 0;
    }
  }

  function readSharedActivity() {
    const shared = readIdleActivity();
    if (shared !== null) applySharedActivity(shared);
  }

  function update() {
    if (loggingOut) return;

    readSharedActivity();

    const elapsed = Date.now() - lastActivityAt;
    const remaining = idleMs - elapsed;

    if (remaining <= 0) {
      logoutNow();
      return;
    }

    if (elapsed >= idleMs - warningMs) {
      warningOpen.value = true;
      secondsLeft.value = Math.max(1, Math.ceil(remaining / 1000));
    } else if (warningOpen.value) {
      warningOpen.value = false;
      secondsLeft.value = 0;
    }
  }

  function revokeToken(token) {
    const base = (import.meta.env.VITE_API_BASE_URL || "/api/v1").replace(
      /\/+$/,
      "",
    );

    // Pakai fetch, bukan axios, agar respons 401 tidak memicu redirect kedua
    // yang menghapus query ?reason=idle.
    fetch(`${base}/auth/logout`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      keepalive: true,
    }).catch(() => {});
  }

  function logoutNow(broadcast = true) {
    if (loggingOut) return;
    loggingOut = true;
    cleanup();

    if (broadcast) broadcastIdleLogout();

    const token = auth.token;
    const current = router.currentRoute.value;
    const redirect = current.name !== "login" ? current.fullPath : null;

    auth.clear();
    if (token) revokeToken(token);

    router.push({
      name: "login",
      query: redirect
        ? { reason: "idle", redirect }
        : { reason: "idle" },
    });
  }

  function stayLoggedIn() {
    markActive();
  }

  function onStorage(event) {
    if (event.key === IDLE_ACTIVITY_KEY && event.newValue) {
      applySharedActivity(Number(event.newValue));
    } else if (event.key === IDLE_LOGOUT_KEY && event.newValue) {
      logoutNow(false);
    }
  }

  function onVisibility() {
    if (document.visibilityState === "visible") update();
  }

  function cleanup() {
    if (timer !== null) {
      clearInterval(timer);
      timer = null;
    }

    for (const eventName of ACTIVITY_EVENTS) {
      window.removeEventListener(eventName, markActive);
    }
    document.removeEventListener("visibilitychange", onVisibility);
    window.removeEventListener("storage", onStorage);
  }

  onMounted(() => {
    const storedActivity = readIdleActivity();
    // Jangan menganggap membuka ulang tab sebagai aktivitas baru: kalau sesi
    // sudah terlalu lama, update() di bawah langsung mengeluarkan pengguna.
    lastActivityAt = storedActivity
      ? Math.min(storedActivity, Date.now())
      : Date.now();
    lastActivityWrite = 0;
    if (!storedActivity) writeActivity(lastActivityAt);

    for (const eventName of ACTIVITY_EVENTS) {
      window.addEventListener(eventName, markActive, { passive: true });
    }
    document.addEventListener("visibilitychange", onVisibility);
    window.addEventListener("storage", onStorage);

    timer = window.setInterval(update, 1000);
    update();
  });

  onBeforeUnmount(cleanup);

  return { warningOpen, secondsLeft, stayLoggedIn, logoutNow };
}
