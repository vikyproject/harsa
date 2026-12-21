<script setup>
import { computed } from "vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import HorizontalBars from "@/components/charts/HorizontalBars.vue";
import { C, compactRupiah } from "@/utils/chart";
import { formatPercent, formatRupiah } from "@/utils/format";

const props = defineProps({
  sponsors: { type: Object, required: true },
  // Tampilkan "N event" pada sponsor teratas. Dimatikan di dalam satu event.
  showEvents: { type: Boolean, default: true },
});

// Urutan alur kesepakatan, dari prospek sampai keputusan akhir
const STATUS = [
  { key: "prospek", label: "Prospek", color: C.sage },
  { key: "dihubungi", label: "Dihubungi", color: C.warn },
  { key: "deal", label: "Deal", color: C.primary },
  { key: "ditolak", label: "Ditolak", color: C.danger },
];

const funnel = computed(() =>
  STATUS.map((status) => {
    const row = props.sponsors.by_status[status.key];

    return {
      key: status.key,
      label: status.label,
      value: row.count,
      display: `${row.count} kesepakatan`,
      sub: row.count > 0 ? formatRupiah(row.value) : "",
      color: status.color,
    };
  }),
);

const top = computed(() =>
  props.sponsors.top.map((sponsor) => ({
    key: sponsor.sponsor_id,
    label: sponsor.name,
    value: Number(sponsor.value),
    display: formatRupiah(sponsor.value),
    sub: props.showEvents ? `${sponsor.events_count} event` : "",
    color: C.primary,
  })),
);
</script>

<template>
  <div class="grid items-start gap-6 lg:grid-cols-2">
    <BaseCard>
      <h3 class="text-base font-extrabold">Konversi sponsor</h3>

      <dl class="mt-5 grid grid-cols-3 gap-4 border-b border-line pb-5">
        <div>
          <dt class="text-xs text-muted">Nilai deal</dt>
          <dd
            class="mt-1 text-lg leading-tight font-extrabold"
            :title="formatRupiah(sponsors.deal_value)"
          >
            {{ compactRupiah(sponsors.deal_value) }}
          </dd>
        </div>
        <div>
          <dt class="text-xs text-muted">Konversi</dt>
          <dd class="mt-1 text-lg leading-tight font-extrabold">
            {{ formatPercent(sponsors.conversion_rate) }}
          </dd>
        </div>
        <div>
          <dt class="text-xs text-muted">Keberhasilan</dt>
          <dd class="mt-1 text-lg leading-tight font-extrabold">
            {{ formatPercent(sponsors.win_rate) }}
          </dd>
        </div>
      </dl>
      <p class="mt-3 text-xs leading-relaxed text-muted">
        Konversi: kesepakatan Deal dibanding semua kesepakatan. Keberhasilan:
        Deal dibanding yang sudah diputuskan (Deal dan Ditolak).
      </p>

      <div class="mt-5">
        <HorizontalBars
          :items="funnel"
          empty-text="Belum ada kesepakatan sponsor."
        />
      </div>
    </BaseCard>

    <BaseCard>
      <h3 class="text-base font-extrabold">Sponsor teratas</h3>
      <p class="mt-1 text-xs text-muted">
        Menurut total nilai kesepakatan berstatus Deal.
      </p>

      <div class="mt-5">
        <HorizontalBars
          :items="top"
          empty-text="Belum ada sponsor dengan status Deal."
        />
      </div>
    </BaseCard>
  </div>
</template>
