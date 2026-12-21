<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import GroupedBarChart from "@/components/charts/GroupedBarChart.vue";
import TrendChart from "@/components/charts/TrendChart.vue";
import { C, monthLong, monthShort } from "@/utils/chart";
import {
  STATUS_META,
  formatDate,
  formatPercent,
  formatRupiah,
} from "@/utils/format";

const props = defineProps({
  finance: { type: Object, required: true },
  year: { type: [Number, String], default: "" },
});

// Anggaran lawan realisasi per event; realisasi yang melebihi anggaran berwarna merah
const categories = computed(() =>
  props.finance.by_event.map((row) => ({
    key: row.event_id,
    label: row.name,
    sub: `${formatDate(row.start_date)} \u00b7 ${STATUS_META[row.status]?.label ?? row.status}`,
    values: { planned: Number(row.planned), spent: Number(row.spent) },
    colors:
      Number(row.spent) > Number(row.planned) ? { spent: C.danger } : undefined,
  })),
);
const barSeries = [
  { key: "planned", label: "Anggaran", color: C.sage },
  { key: "spent", label: "Realisasi", color: C.primary },
];

// Tanpa filter tahun, label memuat dua angka tahun supaya tidak ambigu ("Nov 25", "Jan 26")
const points = computed(() =>
  props.finance.monthly.map((month) => ({
    key: month.month,
    label: props.year
      ? monthShort(month.month)
      : `${monthShort(month.month)} ${month.month.slice(2, 4)}`,
    title: monthLong(month.month),
    values: { income: Number(month.income), expense: Number(month.expense) },
  })),
);
const trendSeries = [
  { key: "income", label: "Pemasukan", color: C.primary, area: true },
  { key: "expense", label: "Pengeluaran", color: C.gold },
];
</script>

<template>
  <div class="space-y-6">
    <div class="grid items-start gap-6 xl:grid-cols-2">
      <BaseCard>
        <h3 class="text-base font-extrabold">
          Anggaran lawan realisasi per event
        </h3>
        <p class="mt-1 text-xs text-muted">
          Sampai 10 event terbaru yang punya angka. Batang merah: realisasi
          melebihi anggaran.
        </p>
        <div class="mt-5">
          <GroupedBarChart
            :categories="categories"
            :series="barSeries"
            :height="300"
            aria-label="Anggaran dan realisasi per event"
            empty-text="Belum ada anggaran atau transaksi yang disetujui pada event yang dipilih."
          />
        </div>
      </BaseCard>

      <BaseCard>
        <h3 class="text-base font-extrabold">
          {{ year ? `Tren bulanan ${year}` : "Tren 12 bulan terakhir" }}
        </h3>
        <p class="mt-1 text-xs text-muted">
          Pemasukan dan pengeluaran yang sudah disetujui, menurut tanggal
          transaksi.
        </p>
        <div class="mt-5">
          <TrendChart
            :points="points"
            :series="trendSeries"
            :height="300"
            :aria-label="
              year
                ? `Pemasukan dan pengeluaran per bulan tahun ${year}`
                : 'Pemasukan dan pengeluaran 12 bulan terakhir'
            "
            empty-text="Belum ada transaksi yang disetujui pada periode ini."
          />
        </div>
      </BaseCard>
    </div>

    <BaseCard v-if="finance.by_event.length" :padded="false">
      <div class="px-6 pt-6">
        <h3 class="text-base font-extrabold">Rincian per event</h3>
        <p class="mt-1 text-xs text-muted">
          Angka yang sama dengan grafik, dalam rupiah lengkap.
        </p>
      </div>

      <div class="mt-4 overflow-x-auto">
        <table class="w-full min-w-[720px] text-left text-sm">
          <thead>
            <tr class="border-y border-line text-xs text-muted">
              <th class="px-6 py-3 font-medium">Event</th>
              <th class="px-3 py-3 font-medium">Status</th>
              <th class="px-3 py-3 text-right font-medium">Anggaran</th>
              <th class="px-3 py-3 text-right font-medium">Realisasi</th>
              <th class="px-3 py-3 text-right font-medium">%</th>
              <th class="px-6 py-3 text-right font-medium">Pemasukan</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in finance.by_event"
              :key="row.event_id"
              class="border-b border-line last:border-0"
            >
              <td class="px-6 py-3.5">
                <RouterLink
                  :to="{
                    name: 'event-financial',
                    params: { id: row.event_id },
                  }"
                  class="font-bold hover:underline"
                >
                  {{ row.name }}
                </RouterLink>
                <p class="text-xs text-muted">
                  Mulai {{ formatDate(row.start_date) }}
                </p>
              </td>
              <td class="px-3 py-3.5">
                <BasePill :tone="STATUS_META[row.status]?.tone ?? 'soft'">{{
                  STATUS_META[row.status]?.label ?? row.status
                }}</BasePill>
              </td>
              <td class="px-3 py-3.5 text-right whitespace-nowrap">
                {{ formatRupiah(row.planned) }}
              </td>
              <td class="px-3 py-3.5 text-right font-bold whitespace-nowrap">
                {{ formatRupiah(row.spent) }}
              </td>
              <td
                class="px-3 py-3.5 text-right font-bold whitespace-nowrap"
                :class="(row.percent ?? 0) > 100 ? 'text-danger' : ''"
              >
                {{ formatPercent(row.percent) }}
              </td>
              <td
                class="px-6 py-3.5 text-right whitespace-nowrap text-primary-dark"
              >
                {{ formatRupiah(row.income) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </BaseCard>
  </div>
</template>
