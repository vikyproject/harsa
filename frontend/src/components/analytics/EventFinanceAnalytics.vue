<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import GroupedBarChart from "@/components/charts/GroupedBarChart.vue";
import TrendChart from "@/components/charts/TrendChart.vue";
import { C, weekLong, weekShort } from "@/utils/chart";
import { formatPercent, formatRupiah } from "@/utils/format";

const props = defineProps({
  finance: { type: Object, required: true }, // { summary, by_category, trend }
  eventId: { type: Number, required: true },
});

// Anggaran lawan realisasi per kategori; realisasi yang melebihi anggaran berwarna merah
const categories = computed(() =>
  props.finance.by_category.map((row) => {
    const over = Number(row.spent) > Number(row.planned);

    return {
      key: row.category,
      label: row.category,
      sub: over
        ? `Melebihi ${formatRupiah(Math.abs(Number(row.remaining)))}`
        : `Sisa ${formatRupiah(row.remaining)}`,
      values: { planned: Number(row.planned), spent: Number(row.spent) },
      colors: over ? { spent: C.danger } : undefined,
    };
  }),
);
const barSeries = [
  { key: "planned", label: "Anggaran", color: C.sage },
  { key: "spent", label: "Realisasi", color: C.primary },
];

// Tren mingguan; tiap minggu dimulai hari Senin
const points = computed(() =>
  props.finance.trend.map((week) => ({
    key: week.week_start,
    label: weekShort(week.week_start),
    title: weekLong(week.week_start),
    values: {
      income: Number(week.income),
      expense: Number(week.expense),
      cumulative: Number(week.cumulative),
    },
  })),
);
const trendSeries = [
  { key: "income", label: "Pemasukan", color: C.primary },
  { key: "expense", label: "Pengeluaran", color: C.gold },
  { key: "cumulative", label: "Saldo kumulatif", color: C.ink, dashed: true },
];

const summary = computed(() => props.finance.summary);
</script>

<template>
  <div class="space-y-6">
    <div class="grid items-start gap-6 xl:grid-cols-2">
      <BaseCard>
        <h3 class="text-base font-extrabold">
          Anggaran lawan realisasi per kategori
        </h3>
        <p class="mt-1 text-xs text-muted">
          Batang merah: realisasi melebihi anggaran kategori itu.
        </p>
        <div class="mt-5">
          <GroupedBarChart
            :categories="categories"
            :series="barSeries"
            :height="300"
            aria-label="Anggaran dan realisasi per kategori"
            empty-text="Belum ada kategori anggaran. Bendahara dapat menambahkannya di tab Financial."
          />
        </div>
      </BaseCard>

      <BaseCard>
        <h3 class="text-base font-extrabold">Tren mingguan</h3>
        <p class="mt-1 text-xs text-muted">
          Transaksi yang sudah disetujui, per minggu (mulai Senin). Garis
          putus-putus: saldo kumulatif.
        </p>
        <div class="mt-5">
          <TrendChart
            :points="points"
            :series="trendSeries"
            :height="300"
            aria-label="Pemasukan, pengeluaran, dan saldo kumulatif per minggu"
            empty-text="Belum ada transaksi yang disetujui untuk event ini."
          />
        </div>
      </BaseCard>
    </div>

    <BaseCard v-if="finance.by_category.length" :padded="false">
      <div class="flex flex-wrap items-start justify-between gap-3 px-6 pt-6">
        <div>
          <h3 class="text-base font-extrabold">Rincian per kategori</h3>
          <p class="mt-1 text-xs text-muted">
            Angka yang sama dengan grafik, dalam rupiah lengkap.
          </p>
        </div>
        <RouterLink
          :to="{ name: 'event-financial', params: { id: eventId } }"
          class="text-[13px] font-bold text-primary hover:underline"
        >
          Buka tab Financial
        </RouterLink>
      </div>

      <div class="mt-4 overflow-x-auto">
        <table class="w-full min-w-[560px] text-left text-sm">
          <thead>
            <tr class="border-y border-line text-xs text-muted">
              <th class="px-6 py-3 font-medium">Kategori</th>
              <th class="px-3 py-3 text-right font-medium">Anggaran</th>
              <th class="px-3 py-3 text-right font-medium">Terpakai</th>
              <th class="px-3 py-3 text-right font-medium">Sisa</th>
              <th class="px-6 py-3 text-right font-medium">%</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in finance.by_category"
              :key="row.category"
              class="border-b border-line"
            >
              <td class="px-6 py-3.5 font-bold">{{ row.category }}</td>
              <td class="px-3 py-3.5 text-right whitespace-nowrap">
                {{ formatRupiah(row.planned) }}
              </td>
              <td class="px-3 py-3.5 text-right font-bold whitespace-nowrap">
                {{ formatRupiah(row.spent) }}
              </td>
              <td
                class="px-3 py-3.5 text-right whitespace-nowrap"
                :class="
                  Number(row.remaining) < 0 ? 'font-bold text-danger' : ''
                "
              >
                {{ formatRupiah(row.remaining) }}
              </td>
              <td
                class="px-6 py-3.5 text-right font-bold whitespace-nowrap"
                :class="(row.percent ?? 0) > 100 ? 'text-danger' : ''"
              >
                {{ formatPercent(row.percent) }}
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="bg-canvas font-extrabold">
              <td class="px-6 py-3.5">Total</td>
              <td class="px-3 py-3.5 text-right whitespace-nowrap">
                {{ formatRupiah(summary.budget_total) }}
              </td>
              <td class="px-3 py-3.5 text-right whitespace-nowrap">
                {{ formatRupiah(summary.expense_total) }}
              </td>
              <td class="px-3 py-3.5 text-right whitespace-nowrap">
                {{
                  formatRupiah(
                    Number(summary.budget_total) -
                      Number(summary.expense_total),
                  )
                }}
              </td>
              <td class="px-6 py-3.5 text-right whitespace-nowrap">
                {{ formatPercent(summary.realization_pct) }}
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
      <p class="px-6 py-4 text-xs text-muted">
        Total terpakai mencakup semua pengeluaran yang disetujui. Pengeluaran
        selalu memakai salah satu kategori anggaran, jadi jumlah per kategori
        sama dengan total.
      </p>
    </BaseCard>
  </div>
</template>
