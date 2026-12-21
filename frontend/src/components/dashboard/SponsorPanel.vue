<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import HorizontalBars from "@/components/charts/HorizontalBars.vue";
import { useAuthStore } from "@/stores/auth";
import { C, compactRupiah } from "@/utils/chart";
import { formatPercent, formatRupiah } from "@/utils/format";

const props = defineProps({
  sponsors: { type: Object, required: true },
});

const auth = useAuthStore();

const STATUS = [
  { key: "deal", label: "Deal", color: C.primary },
  { key: "dihubungi", label: "Dihubungi", color: C.warn },
  { key: "prospek", label: "Prospek", color: C.sage },
  { key: "ditolak", label: "Ditolak", color: C.danger },
];

const items = computed(() =>
  STATUS.map((status) => ({
    key: status.key,
    label: status.label,
    value: props.sponsors.by_status[status.key].count,
    display: `${props.sponsors.by_status[status.key].count} kesepakatan`,
    sub:
      props.sponsors.by_status[status.key].count > 0
        ? formatRupiah(props.sponsors.by_status[status.key].value)
        : "",
    color: status.color,
  })),
);

const top = computed(() => props.sponsors.top.slice(0, 3));
</script>

<template>
  <BaseCard>
    <div class="flex items-center justify-between gap-3">
      <h2 class="text-base font-extrabold">Sponsor</h2>
      <RouterLink
        v-if="auth.canManageAnywhere"
        :to="{ name: 'sponsor' }"
        class="text-[13px] font-bold text-primary hover:underline"
      >
        Semua sponsor
      </RouterLink>
    </div>

    <p
      class="mt-3 text-2xl leading-none font-extrabold"
      :title="formatRupiah(sponsors.deal_value)"
    >
      {{ compactRupiah(sponsors.deal_value) }}
    </p>
    <p class="mt-1.5 text-xs text-muted">
      Nilai deal &middot; konversi
      {{ formatPercent(sponsors.conversion_rate) }} &middot; keberhasilan
      {{ formatPercent(sponsors.win_rate) }}
    </p>

    <div class="mt-5">
      <HorizontalBars
        :items="items"
        empty-text="Belum ada kesepakatan sponsor."
      />
    </div>

    <ul v-if="top.length" class="mt-5 space-y-2.5 border-t border-line pt-5">
      <li
        v-for="sponsor in top"
        :key="sponsor.sponsor_id"
        class="flex min-w-0 items-baseline justify-between gap-3 text-sm"
      >
        <span class="truncate font-bold">{{ sponsor.name }}</span>
        <span class="shrink-0 text-xs text-muted">
          {{ formatRupiah(sponsor.value) }} &middot;
          {{ sponsor.events_count }} event
        </span>
      </li>
    </ul>
  </BaseCard>
</template>
