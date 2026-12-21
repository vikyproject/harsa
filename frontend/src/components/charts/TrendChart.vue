<script setup>
import { computed, ref } from "vue";
import ChartLegend from "@/components/charts/ChartLegend.vue";
import ChartTooltip from "@/components/charts/ChartTooltip.vue";
import { useChartSize } from "@/composables/useChartSize";
import { C, compactRupiah, niceScale, rupiah, truncate } from "@/utils/chart";

// points: [{ key, label, title?, values: { [seriesKey]: number } }]
// series: [{ key, label, color, area?: boolean, dashed?: boolean }]
const props = defineProps({
  points: { type: Array, default: () => [] },
  series: { type: Array, required: true },
  height: { type: Number, default: 260 },
  formatValue: { type: Function, default: rupiah },
  formatAxis: { type: Function, default: compactRupiah },
  ariaLabel: { type: String, default: "Grafik tren" },
  emptyText: { type: String, default: "Belum ada data untuk ditampilkan." },
});

const MARGIN = { top: 16, right: 16, bottom: 32 };
const XPAD = 14;

const { root, width } = useChartSize();
const active = ref(null);
const tip = ref(null);

const valueOf = (point, key) => Number(point.values?.[key] ?? 0);

// Kosong bila tidak ada titik, atau semua nilainya nol
const isEmpty = computed(
  () =>
    props.points.length === 0 ||
    !props.points.some((point) =>
      props.series.some((s) => valueOf(point, s.key) !== 0),
    ),
);
const legend = computed(() =>
  props.series.map((s) => ({
    label: s.label,
    color: s.color,
    line: true,
    dashed: s.dashed,
  })),
);

const scale = computed(() => {
  const all = props.points.flatMap((point) =>
    props.series.map((s) => valueOf(point, s.key)),
  );
  return niceScale(Math.min(0, ...all), Math.max(0, ...all), 4);
});

const left = computed(() =>
  Math.max(
    48,
    Math.max(
      ...scale.value.ticks.map((tick) => props.formatAxis(tick).length),
    ) *
      6.4 +
      14,
  ),
);

const geo = computed(() => {
  const innerW = Math.max(width.value - left.value - MARGIN.right, 10);
  const innerH = props.height - MARGIN.top - MARGIN.bottom;
  const count = props.points.length;
  const span = Math.max(innerW - XPAD * 2, 1);

  return {
    innerW,
    innerH,
    count,
    span,
    stepX: count > 1 ? span / (count - 1) : 0,
  };
});

const x = (index) =>
  left.value +
  XPAD +
  (geo.value.count > 1 ? index * geo.value.stepX : geo.value.span / 2);
const y = (value) =>
  MARGIN.top +
  geo.value.innerH *
    (1 - (value - scale.value.min) / (scale.value.max - scale.value.min));

const lines = computed(() =>
  props.series.map((s) => {
    const coords = props.points.map((point, i) => [
      x(i),
      y(valueOf(point, s.key)),
    ]);
    const d = coords
      .map(
        ([cx, cy], i) =>
          `${i === 0 ? "M" : "L"}${cx.toFixed(1)},${cy.toFixed(1)}`,
      )
      .join(" ");
    const base = y(0).toFixed(1);
    const area =
      s.area && coords.length > 1
        ? `${d} L${coords[coords.length - 1][0].toFixed(1)},${base} L${coords[0][0].toFixed(1)},${base} Z`
        : null;

    return { ...s, coords, d, area };
  }),
);

// Label sumbu X menipis bila sempit, supaya tidak saling menimpa
const labelStep = computed(() =>
  Math.ceil(
    Math.max(geo.value.count, 1) /
      Math.max(1, Math.floor(geo.value.innerW / 54)),
  ),
);
const showMarkers = computed(() => geo.value.count <= 16);

function showAt(index) {
  const point = props.points[index];
  const tops = props.series.map((s) => y(valueOf(point, s.key)));

  active.value = index;
  tip.value = {
    x: x(index),
    y: Math.min(...tops),
    title: point.title ?? point.label,
    rows: props.series.map((s) => ({
      label: s.label,
      value: props.formatValue(valueOf(point, s.key)),
      color: s.color,
    })),
  };
}

function hide() {
  active.value = null;
  tip.value = null;
}

function onMove(event) {
  if (!props.points.length) return;

  const rect = root.value.getBoundingClientRect();
  const px = event.clientX - rect.left - left.value - XPAD;
  const index = geo.value.stepX > 0 ? Math.round(px / geo.value.stepX) : 0;

  showAt(Math.min(Math.max(index, 0), props.points.length - 1));
}

function onFocus() {
  if (props.points.length) showAt(props.points.length - 1);
}

function onKey(event) {
  if (!props.points.length) return;

  const last = props.points.length - 1;
  if (event.key === "ArrowRight")
    showAt(Math.min((active.value ?? -1) + 1, last));
  else if (event.key === "ArrowLeft")
    showAt(Math.max((active.value ?? last + 1) - 1, 0));
  else if (event.key === "Home") showAt(0);
  else if (event.key === "End") showAt(last);
  else if (event.key === "Escape") hide();
  else return;

  event.preventDefault();
}
</script>

<template>
  <div>
    <ChartLegend :items="legend" />

    <p
      v-if="isEmpty"
      class="flex h-35 items-center justify-center rounded-xl bg-canvas px-6 text-center text-sm text-muted"
    >
      {{ emptyText }}
    </p>

    <div
      v-show="!isEmpty"
      ref="root"
      class="relative w-full"
      :style="{ height: height + 'px' }"
    >
      <svg
        v-if="width > 0"
        :width="width"
        :height="height"
        role="img"
        :aria-label="ariaLabel"
        class="block"
        @mouseleave="hide"
      >
        <!-- Garis bantu dan label sumbu Y -->
        <g>
          <template v-for="tick in scale.ticks" :key="tick">
            <line
              :x1="left"
              :x2="left + geo.innerW"
              :y1="y(tick)"
              :y2="y(tick)"
              :stroke="tick === 0 ? C.field : C.line"
              stroke-width="1"
            />
            <text
              :x="left - 8"
              :y="y(tick) + 4"
              text-anchor="end"
              font-size="11"
              :fill="C.muted"
            >
              {{ formatAxis(tick) }}
            </text>
          </template>
        </g>

        <!-- Area, garis, dan penanda -->
        <g v-for="line in lines" :key="line.key">
          <path
            v-if="line.area"
            :d="line.area"
            :fill="line.color"
            opacity="0.12"
          />
          <path
            v-if="line.coords.length > 1"
            :d="line.d"
            fill="none"
            :stroke="line.color"
            stroke-width="2.5"
            stroke-linejoin="round"
            stroke-linecap="round"
            :stroke-dasharray="line.dashed ? '7 5' : undefined"
          />
          <template v-for="(coord, i) in line.coords" :key="i">
            <circle
              v-if="showMarkers || active === i || line.coords.length === 1"
              :cx="coord[0]"
              :cy="coord[1]"
              :r="active === i ? 5 : 3.5"
              :fill="active === i ? line.color : C.surface"
              :stroke="line.color"
              stroke-width="2"
            />
          </template>
        </g>

        <!-- Garis penunjuk titik aktif -->
        <line
          v-if="active !== null"
          :x1="x(active)"
          :x2="x(active)"
          :y1="MARGIN.top"
          :y2="MARGIN.top + geo.innerH"
          :stroke="C.field"
          stroke-width="1"
          stroke-dasharray="3 3"
        />

        <!-- Label sumbu X -->
        <template v-for="(point, i) in points" :key="`x-${point.key}`">
          <text
            v-if="i % labelStep === 0"
            :x="x(i)"
            :y="height - 12"
            text-anchor="middle"
            font-size="11.5"
            font-weight="600"
            :fill="active === i ? C.ink : C.muted"
          >
            {{ truncate(point.label, 9) }}
          </text>
        </template>

        <!-- Lapisan interaksi: kursor, sentuhan, dan keyboard (panah kiri dan kanan) -->
        <rect
          :x="left"
          :y="MARGIN.top"
          :width="geo.innerW"
          :height="geo.innerH + MARGIN.bottom - 6"
          fill="transparent"
          tabindex="0"
          class="cursor-crosshair outline-none"
          :aria-label="`${ariaLabel}. Gunakan tombol panah kiri dan kanan untuk membaca nilai tiap titik.`"
          @mousemove="onMove"
          @pointermove="onMove"
          @focus="onFocus"
          @blur="hide"
          @keydown="onKey"
        />
      </svg>

      <ChartTooltip :tip="tip" :width="width" />
    </div>

    <table class="sr-only">
      <caption>
        {{
          ariaLabel
        }}
      </caption>
      <thead>
        <tr>
          <th scope="col">Periode</th>
          <th v-for="s in series" :key="s.key" scope="col">{{ s.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="point in points" :key="point.key">
          <th scope="row">{{ point.title ?? point.label }}</th>
          <td v-for="s in series" :key="s.key">
            {{ formatValue(valueOf(point, s.key)) }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
