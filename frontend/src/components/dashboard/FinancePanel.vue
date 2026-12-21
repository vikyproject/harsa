<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import TrendChart from "@/components/charts/TrendChart.vue";
import { C, monthLong, monthShort } from "@/utils/chart";
import { formatRupiah } from "@/utils/format";

const props = defineProps({
  finance: { type: Object, required: true },
});

const points = computed(() =>
  props.finance.monthly.map((month) => ({
    key: month.month,
    label: monthShort(month.month),
    title: monthLong(month.month),
    values: { income: Number(month.income), expense: Number(month.expense) },
  })),
);

const series = [
  { key: "income", label: "Pemasukan", color: C.primary, area: true },
  { key: "expense", label: "Pengeluaran", color: C.gold },
];

const negative = computed(() => Number(props.finance.balance) < 0);
</script>

<template>
  <BaseCard>
    <h2 class="text-base font-extrabold">Pemasukan dan pengeluaran</h2>
    <p class="mt-1 text-xs text-muted">
      6 bulan terakhir. Hanya transaksi yang sudah disetujui yang dihitung.
    </p>

    <dl class="mt-5 grid grid-cols-3 gap-4 border-b border-line pb-5">
      <div>
        <dt class="text-xs text-muted">Pemasukan</dt>
        <dd class="mt-1 text-lg leading-tight font-extrabold">
          {{ formatRupiah(finance.income_total) }}
        </dd>
      </div>
      <div>
        <dt class="text-xs text-muted">Pengeluaran</dt>
        <dd class="mt-1 text-lg leading-tight font-extrabold">
          {{ formatRupiah(finance.expense_total) }}
        </dd>
      </div>
      <div>
        <dt class="text-xs text-muted">Saldo</dt>
        <dd
          class="mt-1 text-lg leading-tight font-extrabold"
          :class="negative ? 'text-danger' : 'text-primary-dark'"
        >
          {{ formatRupiah(finance.balance) }}
        </dd>
      </div>
    </dl>

    <div class="mt-5">
      <TrendChart
        :points="points"
        :series="series"
        :height="240"
        aria-label="Pemasukan dan pengeluaran 6 bulan terakhir"
        empty-text="Belum ada transaksi yang disetujui dalam 6 bulan terakhir."
      />
    </div>

    <p
      v-if="finance.pending_count > 0"
      class="mt-5 rounded-xl bg-warn-tint px-4 py-3 text-[13px] font-medium text-warn"
    >
      {{ finance.pending_count }} transaksi menunggu persetujuan dan belum
      dihitung di angka di atas.
      <RouterLink :to="{ name: 'events' }" class="ml-1 font-bold underline"
        >Lihat event</RouterLink
      >
    </p>
  </BaseCard>
</template>
