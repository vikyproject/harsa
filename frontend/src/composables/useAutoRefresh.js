import { onBeforeUnmount, onMounted } from "vue";

/**
 * Memanggil refresh() berkala. getInterval() dibaca setiap kali menjadwalkan, jadi jedanya bisa berubah.
 * Dilewati saat tab tidak terlihat; saat tab terlihat lagi dan data sudah lebih tua dari satu interval, langsung disegarkan.
 * Mengembalikan run() untuk penyegaran manual dan reschedule() untuk menghitung ulang jeda.
 */
export function useAutoRefresh(refresh, getInterval) {
  let timer = null;
  let lastRun = Date.now();
  let running = false;

  async function run() {
    if (running) return;

    running = true;
    try {
      await refresh();
    } finally {
      lastRun = Date.now();
      running = false;
    }
  }

  function schedule() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
      if (document.visibilityState === "visible") await run();
      schedule();
    }, getInterval());
  }

  function onVisibility() {
    if (
      document.visibilityState === "visible" &&
      Date.now() - lastRun >= getInterval()
    )
      run();
  }

  onMounted(() => {
    schedule();
    document.addEventListener("visibilitychange", onVisibility);
  });

  onBeforeUnmount(() => {
    clearTimeout(timer);
    document.removeEventListener("visibilitychange", onVisibility);
  });

  return { run, reschedule: schedule };
}
