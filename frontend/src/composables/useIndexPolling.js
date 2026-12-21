import { onUnmounted, watch } from "vue";

const POLL_INTERVAL = 5000;

export function useIndexPolling(isActive, callback) {
  let timer = null;
  let inFlight = false;

  const stop = watch(
    isActive,
    (active) => {
      if (timer) {
        clearInterval(timer);
        timer = null;
      }

      if (!active) return;

      timer = setInterval(async () => {
        if (inFlight || !isActive()) return;

        inFlight = true;
        try {
          await callback();
        } finally {
          inFlight = false;
        }
      }, POLL_INTERVAL);
    },
    { immediate: true },
  );

  onUnmounted(() => {
    stop();
    if (timer) clearInterval(timer);
  });
}
