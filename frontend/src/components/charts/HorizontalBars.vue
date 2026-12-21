<script setup>
import { computed } from "vue";

// items: [{ key, label, value, display?, sub?, color }]
const props = defineProps({
  items: { type: Array, default: () => [] },
  max: { type: Number, default: null },
  emptyText: { type: String, default: "Belum ada data untuk ditampilkan." },
});

const number = (item) => Number(item.value) || 0;
const ceiling = computed(
  () => props.max ?? Math.max(0, ...props.items.map(number)),
);
const isEmpty = computed(() => !props.items.some((item) => number(item) > 0));

// Batang yang bernilai selalu terlihat, walau sangat kecil dibanding yang terbesar
function barWidth(item) {
  if (number(item) <= 0 || ceiling.value <= 0) return 0;

  return Math.max(3, Math.round((number(item) / ceiling.value) * 100));
}
</script>

<template>
  <p
    v-if="isEmpty"
    class="flex h-35 items-center justify-center rounded-xl bg-canvas px-6 text-center text-sm text-muted"
  >
    {{ emptyText }}
  </p>

  <ul v-else class="space-y-4">
    <li v-for="item in items" :key="item.key">
      <div class="flex items-baseline justify-between gap-3 text-sm">
        <span class="font-bold">{{ item.label }}</span>
        <span class="text-muted">{{ item.display ?? item.value }}</span>
      </div>
      <div
        class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-line"
        aria-hidden="true"
      >
        <div
          class="h-full rounded-full transition-all"
          :style="{ width: barWidth(item) + '%', background: item.color }"
        />
      </div>
      <p v-if="item.sub" class="mt-1 text-xs text-muted">{{ item.sub }}</p>
    </li>
  </ul>
</template>
