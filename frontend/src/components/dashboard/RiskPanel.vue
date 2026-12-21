<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import DonutChart from "@/components/charts/DonutChart.vue";
import { C } from "@/utils/chart";
import { RISK_LEVEL } from "@/utils/format";

const props = defineProps({
  risks: { type: Object, required: true },
});

const segments = computed(() => [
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

const top = computed(() => props.risks.top.slice(0, 3));
</script>

<template>
  <BaseCard>
    <h2 class="text-base font-extrabold">Risiko terbuka</h2>
    <p class="mt-1 text-xs text-muted">
      Risiko yang belum ditutup, menurut tingkat.
    </p>

    <div class="mt-5">
      <DonutChart
        :segments="segments"
        :size="132"
        :thickness="18"
        :center-value="String(risks.open_total)"
        center-label="risiko"
        aria-label="Risiko terbuka menurut tingkat"
        empty-text="Belum ada risiko terbuka."
      />
    </div>

    <ul v-if="top.length" class="mt-5 space-y-3 border-t border-line pt-5">
      <li
        v-for="risk in top"
        :key="risk.risk_id"
        class="flex min-w-0 items-start justify-between gap-3"
      >
        <div class="min-w-0">
          <RouterLink
            v-if="risk.event"
            :to="{ name: 'event-risiko', params: { id: risk.event.event_id } }"
            class="block truncate text-sm font-bold hover:underline"
          >
            {{ risk.title }}
          </RouterLink>
          <p v-else class="truncate text-sm font-bold">{{ risk.title }}</p>
          <p class="truncate text-xs text-muted">
            {{ risk.event?.name
            }}<template v-if="risk.owner"> &middot; {{ risk.owner }}</template>
          </p>
        </div>
        <BasePill :tone="RISK_LEVEL[risk.level].tone" class="shrink-0"
          >Skor {{ risk.score }}</BasePill
        >
      </li>
    </ul>
  </BaseCard>
</template>
