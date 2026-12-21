<script setup>
import { computed } from "vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import { formatRupiah } from "@/utils/format";

const props = defineProps({
  summary: { type: Object, required: true },
});

const hasBudget = computed(() => Number(props.summary.budget_total) > 0);
const overBudget = computed(() => (props.summary.realization_pct ?? 0) > 100);
const barWidth = computed(() =>
  Math.min(props.summary.realization_pct ?? 0, 100),
);
</script>

<template>
  <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
    <BaseCard>
      <p class="text-[13px] font-medium text-muted">Pemasukan</p>
      <p class="mt-2 text-[26px] leading-none font-extrabold">
        {{ formatRupiah(summary.income_total) }}
      </p>
      <p class="mt-2.5 text-xs text-muted">Transaksi disetujui</p>
    </BaseCard>

    <BaseCard>
      <p class="text-[13px] font-medium text-muted">Pengeluaran</p>
      <p class="mt-2 text-[26px] leading-none font-extrabold">
        {{ formatRupiah(summary.expense_total) }}
      </p>
      <p class="mt-2.5 text-xs text-muted">
        {{
          hasBudget
            ? `Dari anggaran ${formatRupiah(summary.budget_total)}`
            : "Belum ada anggaran"
        }}
      </p>
    </BaseCard>

    <BaseCard>
      <p class="text-[13px] font-medium text-muted">Saldo event</p>
      <p
        class="mt-2 text-[26px] leading-none font-extrabold"
        :class="Number(summary.balance) < 0 ? 'text-danger' : ''"
      >
        {{ formatRupiah(summary.balance) }}
      </p>
      <p class="mt-2.5 text-xs text-muted">Pemasukan dikurangi pengeluaran</p>
    </BaseCard>

    <BaseCard>
      <p class="text-[13px] font-medium text-muted">Realisasi anggaran</p>
      <p
        class="mt-2 text-[26px] leading-none font-extrabold"
        :class="overBudget ? 'text-danger' : ''"
      >
        {{ hasBudget ? `${summary.realization_pct}%` : "-" }}
      </p>
      <div
        v-if="hasBudget"
        class="mt-3.5 h-1.5 overflow-hidden rounded-full bg-line"
      >
        <div
          class="h-full rounded-full"
          :class="overBudget ? 'bg-danger' : 'bg-primary'"
          :style="{ width: barWidth + '%' }"
        />
      </div>
      <p v-else class="mt-2.5 text-xs text-muted">Belum ada anggaran</p>
    </BaseCard>
  </div>
</template>
