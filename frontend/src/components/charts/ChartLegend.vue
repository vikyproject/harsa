<script setup>
import { C } from "@/utils/chart";

// items: [{ label, color, dashed?, line? }]. dashed dan line menampilkan garis pendek, bukan kotak.
defineProps({
  items: { type: Array, default: () => [] },
});
</script>

<template>
  <ul
    v-if="items.length"
    class="mb-3 flex flex-wrap gap-x-5 gap-y-1.5 text-xs text-muted"
  >
    <li v-for="item in items" :key="item.label" class="flex items-center gap-2">
      <svg width="18" height="10" aria-hidden="true">
        <line
          v-if="item.dashed || item.line"
          x1="0"
          y1="5"
          x2="18"
          y2="5"
          :stroke="item.color"
          stroke-width="2.5"
          stroke-linecap="round"
          :stroke-dasharray="item.dashed ? '5 4' : undefined"
        />
        <rect v-else y="0" width="10" height="10" rx="2.5" :fill="item.color" />
      </svg>
      {{ item.label }}
    </li>
  </ul>
</template>
