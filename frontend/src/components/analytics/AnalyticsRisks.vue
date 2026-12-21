<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import DonutChart from "@/components/charts/DonutChart.vue";
import HorizontalBars from "@/components/charts/HorizontalBars.vue";
import { C } from "@/utils/chart";
import { RISK_LEVEL, RISK_STATUS } from "@/utils/format";

const props = defineProps({
  risks: { type: Object, required: true },
  showEvent: { type: Boolean, default: true },
});

const levels = computed(() => [
  {
    key: "tinggi",
    label: "Tinggi",
    value: props.risks.level_counts.tinggi,
    color: C.danger,
  },
  {
    key: "sedang",
    label: "Sedang",
    value: props.risks.level_counts.sedang,
    color: C.warn,
  },
  {
    key: "rendah",
    label: "Rendah",
    value: props.risks.level_counts.rendah,
    color: C.sage,
  },
]);

const STATUS_COLOR = {
  terbuka: C.gold,
  dimitigasi: C.primary,
  ditutup: C.sage,
};

const statuses = computed(() =>
  ["terbuka", "dimitigasi", "ditutup"].map((key) => ({
    key,
    label: RISK_STATUS[key].label,
    value: props.risks.status_counts[key],
    display: `${props.risks.status_counts[key]} risiko`,
    color: STATUS_COLOR[key],
  })),
);

const categories = computed(() =>
  props.risks.categories.map((row) => ({
    key: row.category,
    label: row.category,
    value: row.count,
    display: `${row.count} risiko`,
    color: C.warn,
  })),
);
</script>

<template>
  <div class="space-y-6">
    <div class="grid items-start gap-6 lg:grid-cols-2">
      <BaseCard>
        <h3 class="text-base font-extrabold">Risiko menurut tingkat</h3>
        <p class="mt-1 text-xs text-muted">Hanya risiko yang belum ditutup.</p>
        <div class="mt-5">
          <DonutChart
            :segments="levels"
            :center-value="String(risks.open_total)"
            center-label="risiko aktif"
            aria-label="Risiko menurut tingkat"
            empty-text="Belum ada risiko aktif."
          />
        </div>
      </BaseCard>

      <BaseCard>
        <h3 class="text-base font-extrabold">Status dan kategori</h3>
        <p class="mt-1 text-xs text-muted">
          Status mencakup semua risiko, termasuk yang sudah ditutup.
        </p>

        <div class="mt-5">
          <HorizontalBars :items="statuses" empty-text="Belum ada risiko." />
        </div>

        <p
          class="mt-6 mb-3 text-xs font-bold tracking-wide text-muted uppercase"
        >
          Kategori teratas (risiko aktif)
        </p>
        <HorizontalBars
          :items="categories"
          empty-text="Belum ada risiko yang punya kategori."
        />
      </BaseCard>
    </div>

    <BaseCard>
      <h3 class="text-base font-extrabold">Risiko teratas</h3>
      <p class="mt-1 text-xs text-muted">
        Lima risiko aktif dengan skor tertinggi.
      </p>

      <p v-if="!risks.top.length" class="mt-6 text-sm text-muted">
        Belum ada risiko aktif.
      </p>

      <ul v-else class="mt-5 divide-y divide-line">
        <li
          v-for="risk in risks.top"
          :key="risk.risk_id"
          class="flex items-start justify-between gap-4 py-3.5 first:pt-0 last:pb-0"
        >
          <div class="min-w-0">
            <RouterLink
              v-if="risk.event"
              :to="{
                name: 'event-risiko',
                params: { id: risk.event.event_id },
              }"
              class="block truncate text-sm font-bold hover:underline"
            >
              {{ risk.title }}
            </RouterLink>
            <p v-else class="truncate text-sm font-bold">{{ risk.title }}</p>
            <p class="mt-0.5 truncate text-xs text-muted">
              <template v-if="showEvent && risk.event"
                >{{ risk.event.name }} &middot;
              </template>
              <template v-if="risk.owner"
                >Penanggung jawab: {{ risk.owner }}</template
              >
              <template v-else>Belum ada penanggung jawab</template>
            </p>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <BasePill
              :tone="RISK_STATUS[risk.status].tone"
              class="h-6! text-[11px]!"
              >{{ RISK_STATUS[risk.status].label }}</BasePill
            >
            <BasePill :tone="RISK_LEVEL[risk.level].tone"
              >Skor {{ risk.score }}</BasePill
            >
          </div>
        </li>
      </ul>
    </BaseCard>
  </div>
</template>
