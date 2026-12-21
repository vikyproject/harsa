import { onBeforeUnmount, onMounted, ref } from "vue";

/** Lebar sebuah wadah, diperbarui otomatis saat ukurannya berubah. Pasang `root` pada wadahnya. */
export function useChartSize() {
  const root = ref(null);
  const width = ref(0);
  let observer = null;

  onMounted(() => {
    if (!root.value) return;

    width.value = Math.floor(root.value.clientWidth);
    observer = new ResizeObserver((entries) => {
      width.value = Math.floor(entries[0].contentRect.width);
    });
    observer.observe(root.value);
  });

  onBeforeUnmount(() => observer?.disconnect());

  return { root, width };
}
