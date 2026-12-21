<script setup>
import { computed, ref } from "vue";
import ChartLegend from "@/components/charts/ChartLegend.vue";
import ChartTooltip from "@/components/charts/ChartTooltip.vue";
import { useChartSize } from "@/composables/useChartSize";
import { C, compactRupiah, niceScale, rupiah, truncate } from "@/utils/chart";

// categories: [{ key, label, sub?, values: { [seriesKey]: number }, colors?: { [seriesKey]: warna } }]
// series: [{ key, label, color }]
const props = defineProps({
  categories: { type: Array, default: () => [] },
  series: { type: Array, required: true },
  height: { type: Number, default: 280 },
  formatValue: { type: Function, default: rupiah },
  formatAxis: { type: Function, default: compactRupiah },
  ariaLabel: { type: String, default: "Grafik batang" },
  emptyText: { type: String, default: "Belum ada data untuk ditampilkan." },
});

const MARGIN = { top: 16, right: 12, bottom: 34 };

const { root, width } = useChartSize();
const active = ref(null);
const tip = ref(null);

const valueOf = (category, key) => Number(category.values?.[key] ?? 0);

const isEmpty = computed(
  () =>
    !props.categories.some((category) =>
      props.series.some((s) => valueOf(category, s.key) > 0),
    ),
);
const legend = computed(() =>
  props.series.map((s) => ({ label: s.label, color: s.color })),
);

const scale = computed(() => {
  const all = props.categories.flatMap((category) =>
    props.series.map((s) => valueOf(category, s.key)),
  );
  return niceScale(0, Math.max(0, ...all), 4);
});

// Margin kiri menyesuaikan label sumbu Y terpanjang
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
  const count = Math.max(props.categories.length, 1);
  const band = innerW / count;
  const gap = 4;
  const groupW = Math.min(
    band * 0.74,
    props.series.length * 46 + (props.series.length - 1) * gap,
  );
  const barW = Math.max(
    4,
    (groupW - gap * (props.series.length - 1)) / props.series.length,
  );

  return { innerW, innerH, band, gap, groupW, barW };
});

const y = (value) =>
  MARGIN.top +
  geo.value.innerH *
    (1 - (value - scale.value.min) / (scale.value.max - scale.value.min));

const bars = computed(() =>
  props.categories.flatMap((category, i) =>
    props.series.map((s, j) => {
      const value = valueOf(category, s.key);
      const top = y(value);
      const base = y(0);

      return {
        key: `${category.key}-${s.key}`,
        category: i,
        x:
          left.value +
          i * geo.value.band +
          (geo.value.band - geo.value.groupW) / 2 +
          j * (geo.value.barW + geo.value.gap),
        y: Math.min(top, base),
        height: Math.abs(base - top),
        value,
        color: category.colors?.[s.key] ?? s.color,
      };
    }),
  ),
);

// Nilai di atas batang hanya bila cukup lega
const showValues = computed(
  () => geo.value.barW >= 40 && props.categories.length <= 8,
);
const labelChars = computed(() => Math.floor(geo.value.band / 6.4));

function rowsFor(category) {
  return props.series.map((s) => ({
    label: s.label,
    value: props.formatValue(valueOf(category, s.key)),
    color: category.colors?.[s.key] ?? s.color,
  }));
}

function describe(category) {
  return `${category.label}: ${props.series.map((s) => `${s.label} ${props.formatValue(valueOf(category, s.key))}`).join(", ")}`;
}

function showAt(index, x, yPos) {
  const category = props.categories[index];
  active.value = index;
  tip.value = {
    x,
    y: yPos,
    title: category.label,
    subtitle: category.sub ?? null,
    rows: rowsFor(category),
  };
}

function onMove(index, event) {
  const rect = root.value.getBoundingClientRect();
  showAt(index, event.clientX - rect.left, event.clientY - rect.top);
}

function onFocus(index) {
  showAt(
    index,
    left.value + index * geo.value.band + geo.value.band / 2,
    MARGIN.top + 24,
  );
}

function hide() {
  active.value = null;
  tip.value = null;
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

        <!-- Sorotan kelompok yang sedang aktif -->
        <rect
          v-if="active !== null"
          :x="left + active * geo.band"
          :y="MARGIN.top"
          :width="geo.band"
          :height="geo.innerH"
          :fill="C.canvas"
        />

        <!-- Batang dan nilainya -->
        <g v-for="bar in bars" :key="bar.key">
          <rect
            v-if="bar.height > 0"
            :x="bar.x"
            :y="bar.y"
            :width="geo.barW"
            :height="Math.max(bar.height, 1.5)"
            rx="4"
            :fill="bar.color"
            :opacity="active === null || active === bar.category ? 1 : 0.55"
          />
          <text
            v-if="showValues && bar.value > 0"
            :x="bar.x + geo.barW / 2"
            :y="bar.y - 5"
            text-anchor="middle"
            font-size="10.5"
            font-weight="700"
            :fill="C.muted"
          >
            {{ formatAxis(bar.value) }}
          </text>
        </g>

        <!-- Label sumbu X -->
        <text
          v-for="(category, i) in categories"
          :key="`x-${category.key}`"
          :x="left + i * geo.band + geo.band / 2"
          :y="height - 12"
          text-anchor="middle"
          font-size="11.5"
          font-weight="600"
          :fill="active === i ? C.ink : C.muted"
        >
          <title>{{ category.label }}</title>
          {{ truncate(category.label, labelChars) }}
        </text>

        <!-- Lapisan interaksi: tiap kelompok bisa disorot kursor dan difokus keyboard -->
        <rect
          v-for="(category, i) in categories"
          :key="`hit-${category.key}`"
          :x="left + i * geo.band"
          :y="MARGIN.top"
          :width="geo.band"
          :height="geo.innerH + MARGIN.bottom - 6"
          fill="transparent"
          tabindex="0"
          class="cursor-pointer outline-none"
          :aria-label="describe(category)"
          @mouseenter="onMove(i, $event)"
          @mousemove="onMove(i, $event)"
          @focus="onFocus(i)"
          @blur="hide"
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
          <th scope="col">Kategori</th>
          <th v-for="s in series" :key="s.key" scope="col">{{ s.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="category in categories" :key="category.key">
          <th scope="row">{{ category.label }}</th>
          <td v-for="s in series" :key="s.key">
            {{ formatValue(valueOf(category, s.key)) }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
