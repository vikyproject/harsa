<script setup>
import { computed } from "vue";

// tip: { x, y, title, subtitle?, rows: [{ label, value, color }] } dalam koordinat wadah grafik
const props = defineProps({
  tip: { type: Object, default: null },
  width: { type: Number, default: 0 },
});

const WIDTH = 210;

const style = computed(() => {
  if (!props.tip) return {};

  let left = props.tip.x + 14;
  if (left + WIDTH > props.width) left = props.tip.x - WIDTH - 14;

  return {
    left: `${Math.max(4, left)}px`,
    top: `${Math.max(4, props.tip.y - 12)}px`,
    width: `${WIDTH}px`,
  };
});
</script>

<template>
  <div
    v-if="tip"
    class="pointer-events-none absolute z-10 rounded-xl border border-line bg-surface px-3.5 py-2.5 text-xs shadow-sm"
    :style="style"
    role="status"
  >
    <p class="font-extrabold">{{ tip.title }}</p>
    <p v-if="tip.subtitle" class="mt-0.5 text-muted">{{ tip.subtitle }}</p>
    <ul class="mt-2 space-y-1">
      <li
        v-for="row in tip.rows"
        :key="row.label"
        class="flex items-center justify-between gap-3"
      >
        <span class="flex items-center gap-2 text-muted">
          <span
            class="size-2 shrink-0 rounded-full"
            :style="{ background: row.color }"
          />
          {{ row.label }}
        </span>
        <span class="font-bold text-ink">{{ row.value }}</span>
      </li>
    </ul>
  </div>
</template>
