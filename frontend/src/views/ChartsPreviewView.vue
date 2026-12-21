<script setup>
import { computed, ref } from "vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import DonutChart from "@/components/charts/DonutChart.vue";
import GroupedBarChart from "@/components/charts/GroupedBarChart.vue";
import HorizontalBars from "@/components/charts/HorizontalBars.vue";
import TrendChart from "@/components/charts/TrendChart.vue";
import {
  C,
  monthLong,
  monthShort,
  rupiah,
  weekLong,
  weekShort,
} from "@/utils/chart";

const narrow = ref(false);
const juta = (value) => value * 1000000;

// Anggaran lawan realisasi per event; satu event melebihi anggaran (batang merah)
const budgetCategories = [
  {
    key: 1,
    label: "Turnamen Mobile Legends Antar Fakultas",
    values: { planned: juta(14), spent: juta(9.2) },
  },
  {
    key: 2,
    label: "Seminar Karier",
    values: { planned: juta(6), spent: juta(6.8) },
    colors: { spent: C.danger },
  },
  {
    key: 3,
    label: "Bazar Kampus",
    values: { planned: juta(3.5), spent: juta(1) },
  },
  {
    key: 4,
    label: "Workshop Desain Grafis",
    values: { planned: juta(2), spent: 0 },
  },
  {
    key: 5,
    label: "Lomba Futsal",
    values: { planned: juta(9), spent: juta(8.1) },
  },
];
const budgetSeries = [
  { key: "planned", label: "Anggaran", color: C.sage },
  { key: "spent", label: "Realisasi", color: C.primary },
];

// Tren bulanan 12 bulan; beberapa bulan kosong
const incomeByMonth = [0, 0, 12, 0, 0, 5, 0, 0, 8, 21, 0, 0];
const expenseByMonth = [0, 0, 4, 3, 0, 2, 0, 1, 9, 4.2, 0, 0];
const monthlyPoints = incomeByMonth.map((income, i) => {
  const month = `2026-${String(i + 1).padStart(2, "0")}`;
  return {
    key: month,
    label: monthShort(month),
    title: monthLong(month),
    values: { income: juta(income), expense: juta(expenseByMonth[i]) },
  };
});
const monthlySeries = [
  { key: "income", label: "Pemasukan", color: C.primary, area: true },
  { key: "expense", label: "Pengeluaran", color: C.gold },
];

// Tren mingguan dengan saldo kumulatif yang sempat negatif
const weeks = [
  "2026-09-07",
  "2026-09-14",
  "2026-09-21",
  "2026-09-28",
  "2026-10-05",
  "2026-10-12",
];
const weeklyIncome = [0, 2, 0, 0, 21, 0];
const weeklyExpense = [4, 1, 3, 0, 5, 3.2];
const weeklyPoints = (() => {
  let balance = 0;
  return weeks.map((week, i) => {
    balance += juta(weeklyIncome[i]) - juta(weeklyExpense[i]);
    return {
      key: week,
      label: weekShort(week),
      title: weekLong(week),
      values: {
        income: juta(weeklyIncome[i]),
        expense: juta(weeklyExpense[i]),
        cumulative: balance,
      },
    };
  });
})();
const weeklySeries = [
  { key: "income", label: "Pemasukan", color: C.primary },
  { key: "expense", label: "Pengeluaran", color: C.gold },
  { key: "cumulative", label: "Saldo kumulatif", color: C.ink, dashed: true },
];

const singlePoint = [
  {
    key: "x",
    label: "Okt",
    title: "Okt 2026",
    values: { income: juta(5), expense: juta(2) },
  },
];

const riskSegments = [
  { key: "tinggi", label: "Tinggi", value: 2, color: C.danger },
  { key: "sedang", label: "Sedang", value: 1, color: C.warn },
  { key: "rendah", label: "Rendah", value: 1, color: C.sage },
];
const sponsorSegments = [
  { key: "prospek", label: "Prospek", value: 1, color: C.sage },
  { key: "dihubungi", label: "Dihubungi", value: 1, color: C.warn },
  { key: "deal", label: "Deal", value: 2, color: C.primary },
  { key: "ditolak", label: "Ditolak", value: 0, color: C.danger },
];
const funnel = [
  {
    key: "prospek",
    label: "Prospek",
    value: 6,
    display: "6 sponsor",
    color: C.sage,
  },
  {
    key: "dihubungi",
    label: "Dihubungi",
    value: 4,
    display: "4 sponsor",
    color: C.warn,
  },
  {
    key: "deal",
    label: "Deal",
    value: 2,
    display: "2 sponsor",
    sub: "Rp 12.000.000",
    color: C.primary,
  },
  {
    key: "ditolak",
    label: "Ditolak",
    value: 1,
    display: "1 sponsor",
    color: C.danger,
  },
];

const wrapperClass = computed(() => (narrow.value ? "max-w-[340px]" : ""));
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Uji grafik</h1>
        <p class="mt-1 text-sm text-muted">
          Halaman sementara untuk memeriksa komponen grafik dengan data contoh.
        </p>
      </div>
      <BaseButton @click="narrow = !narrow">{{
        narrow ? "Lebar penuh" : "Uji lebar sempit (340 px)"
      }}</BaseButton>
    </div>

    <div class="mt-6 space-y-6" :class="wrapperClass">
      <BaseCard>
        <h2 class="mb-4 text-base font-extrabold">
          Anggaran lawan realisasi (batang berkelompok)
        </h2>
        <GroupedBarChart
          :categories="budgetCategories"
          :series="budgetSeries"
          aria-label="Anggaran dan realisasi per event"
        />
        <p class="mt-3 text-xs text-muted">
          Event kedua melebihi anggaran, jadi batang realisasinya merah.
        </p>
      </BaseCard>

      <BaseCard>
        <h2 class="mb-4 text-base font-extrabold">
          Tren bulanan (garis dan area)
        </h2>
        <TrendChart
          :points="monthlyPoints"
          :series="monthlySeries"
          aria-label="Pemasukan dan pengeluaran per bulan"
        />
      </BaseCard>

      <BaseCard>
        <h2 class="mb-4 text-base font-extrabold">
          Tren mingguan dengan saldo kumulatif (ada nilai negatif)
        </h2>
        <TrendChart
          :points="weeklyPoints"
          :series="weeklySeries"
          aria-label="Tren mingguan dan saldo kumulatif"
        />
      </BaseCard>

      <div
        class="grid gap-6 lg:grid-cols-2"
        :class="narrow ? 'lg:grid-cols-1' : ''"
      >
        <BaseCard>
          <h2 class="mb-4 text-base font-extrabold">
            Risiko menurut tingkat (donat)
          </h2>
          <DonutChart
            :segments="riskSegments"
            center-value="4"
            center-label="risiko aktif"
            aria-label="Risiko menurut tingkat"
          />
        </BaseCard>
        <BaseCard>
          <h2 class="mb-4 text-base font-extrabold">
            Status sponsor (donat, satu segmen bernilai nol)
          </h2>
          <DonutChart
            :segments="sponsorSegments"
            center-value="4"
            center-label="kesepakatan"
            aria-label="Kesepakatan sponsor menurut status"
          />
        </BaseCard>
      </div>

      <BaseCard>
        <h2 class="mb-4 text-base font-extrabold">
          Corong sponsor (batang mendatar)
        </h2>
        <HorizontalBars :items="funnel" />
      </BaseCard>

      <BaseCard>
        <h2 class="mb-4 text-base font-extrabold">Satu titik data</h2>
        <TrendChart
          :points="singlePoint"
          :series="monthlySeries"
          aria-label="Satu titik"
        />
      </BaseCard>

      <BaseCard>
        <h2 class="mb-5 text-base font-extrabold">Keadaan kosong</h2>
        <div
          class="grid gap-5 sm:grid-cols-2"
          :class="narrow ? 'sm:grid-cols-1' : ''"
        >
          <GroupedBarChart
            :categories="[]"
            :series="budgetSeries"
            empty-text="Belum ada anggaran atau realisasi."
          />
          <TrendChart
            :points="
              monthlyPoints.map((p) => ({
                ...p,
                values: { income: 0, expense: 0 },
              }))
            "
            :series="monthlySeries"
            empty-text="Belum ada transaksi yang disetujui."
          />
          <DonutChart
            :segments="[
              { key: 'a', label: 'Tinggi', value: 0, color: C.danger },
            ]"
            empty-text="Belum ada risiko aktif."
          />
          <HorizontalBars
            :items="[]"
            empty-text="Belum ada kesepakatan sponsor."
          />
        </div>
      </BaseCard>
    </div>
  </div>
</template>
