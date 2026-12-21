<script setup>
import { computed, ref } from "vue";
import { C } from "@/utils/chart";

// segments: [{ key, label, value, color }]
const props = defineProps({
  segments: { type: Array, default: () => [] },
  size: { type: Number, default: 176 },
  thickness: { type: Number, default: 24 },
  centerValue: { type: [String, Number], default: "" },
  centerLabel: { type: String, default: "" },
  formatValue: { type: Function, default: (value) => String(value) },
  ariaLabel: { type: String, default: "Grafik donat" },
  emptyText: { type: String, default: "Belum ada data untuk ditampilkan." },
});

const hovered = ref(null);

const positive = (segment) => Math.max(0, Number(segment.value) || 0);
const total = computed(() =>
  props.segments.reduce((sum, segment) => sum + positive(segment), 0),
);
const isEmpty = computed(() => total.value <= 0);

const radius = computed(() => (props.size - props.thickness) / 2);
const circumference = computed(() => 2 * Math.PI * radius.value);

// Tiap segmen digambar sebagai lingkaran bergaris putus-putus, dengan celah kecil di antaranya
const arcs = computed(() => {
  const drawn = props.segments.filter((segment) => positive(segment) > 0);
  const gap = drawn.length > 1 ? 2.5 : 0;
  let offset = 0;

  return drawn.map((segment) => {
    const part = (positive(segment) / total.value) * circumference.value;
    const length = Math.max(0, part - gap);
    const arc = {
      ...segment,
      dasharray: `${length} ${circumference.value - length}`,
      dashoffset: -offset,
    };
    offset += part;

    return arc;
  });
});

function percent(segment) {
  return total.value > 0
    ? Math.round((positive(segment) / total.value) * 100)
    : 0;
}
</script>

<template>
  <p
    v-if="isEmpty"
    class="flex h-35 items-center justify-center rounded-xl bg-canvas px-6 text-center text-sm text-muted"
  >
    {{ emptyText }}
  </p>

  <div v-else class="flex flex-wrap items-center gap-x-8 gap-y-5">
    <svg
      :width="size"
      :height="size"
      role="img"
      :aria-label="ariaLabel"
      class="shrink-0"
      @mouseleave="hovered = null"
    >
      <circle
        :cx="size / 2"
        :cy="size / 2"
        :r="radius"
        fill="none"
        :stroke="C.line"
        :stroke-width="thickness"
      />
      <g :transform="`rotate(-90 ${size / 2} ${size / 2})`">
        <circle
          v-for="arc in arcs"
          :key="arc.key"
          :cx="size / 2"
          :cy="size / 2"
          :r="radius"
          fill="none"
          :stroke="arc.color"
          :stroke-width="hovered === arc.key ? thickness + 4 : thickness"
          :stroke-dasharray="arc.dasharray"
          :stroke-dashoffset="arc.dashoffset"
          :opacity="hovered === null || hovered === arc.key ? 1 : 0.35"
          class="cursor-pointer transition-all"
          @mouseenter="hovered = arc.key"
        />
      </g>
      <text
        v-if="centerValue !== ''"
        :x="size / 2"
        :y="size / 2 + 4"
        text-anchor="middle"
        font-size="28"
        font-weight="800"
        :fill="C.ink"
      >
        {{ centerValue }}
      </text>
      <text
        v-if="centerLabel"
        :x="size / 2"
        :y="size / 2 + 24"
        text-anchor="middle"
        font-size="12"
        :fill="C.muted"
      >
        {{ centerLabel }}
      </text>
    </svg>

    <ul class="min-w-40 flex-1 space-y-2.5">
      <li
        v-for="segment in segments"
        :key="segment.key"
        class="flex items-center justify-between gap-4 text-sm transition"
        :class="hovered === null || hovered === segment.key ? '' : 'opacity-40'"
        @mouseenter="hovered = segment.key"
        @mouseleave="hovered = null"
      >
        <span class="flex items-center gap-2.5">
          <span
            class="size-3 shrink-0 rounded-sm"
            :style="{ background: segment.color }"
          />
          <span
            :class="positive(segment) > 0 ? 'font-semibold' : 'text-muted'"
            >{{ segment.label }}</span
          >
        </span>
        <span class="whitespace-nowrap">
          <strong class="font-extrabold">{{
            formatValue(positive(segment))
          }}</strong>
          <span class="ml-1.5 text-xs text-muted">{{ percent(segment) }}%</span>
        </span>
      </li>
    </ul>
  </div>
</template>
