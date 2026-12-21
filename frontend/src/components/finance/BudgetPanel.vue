<script setup>
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import { formatRupiah } from "@/utils/format";

defineProps({
  budgets: { type: Array, default: () => [] },
  totals: { type: Object, default: () => ({ planned: "0.00", spent: "0.00" }) },
  loading: Boolean,
  canManage: Boolean,
});
const emit = defineEmits(["add", "edit"]);

function barWidth(percent) {
  return Math.min(percent ?? 0, 100);
}
</script>

<template>
  <BaseCard :class="loading ? 'opacity-60' : ''">
    <div class="flex items-start justify-between gap-3">
      <div>
        <h2 class="text-base font-extrabold">Anggaran per kategori</h2>
        <p class="mt-1 text-xs text-muted">
          Direncanakan dan realisasi (hanya transaksi yang disetujui)
        </p>
      </div>
      <BaseButton
        v-if="canManage && budgets.length"
        size="sm"
        @click="emit('add')"
        >Tambah kategori</BaseButton
      >
    </div>

    <div v-if="!budgets.length && !loading" class="mt-8">
      <p class="text-sm text-muted">Belum ada kategori anggaran.</p>
      <BaseButton
        v-if="canManage"
        class="mt-4"
        variant="primary"
        size="sm"
        @click="emit('add')"
      >
        Tambah kategori anggaran
      </BaseButton>
    </div>

    <ul v-else class="mt-6 space-y-6">
      <li v-for="budget in budgets" :key="budget.budget_id">
        <div class="flex items-baseline justify-between gap-3">
          <p class="text-[15px] font-bold">{{ budget.category }}</p>
          <div class="flex items-baseline gap-4">
            <p class="text-xs whitespace-nowrap text-muted">
              {{ formatRupiah(budget.spent) }} dari
              {{ formatRupiah(budget.planned_amount) }}
            </p>
            <button
              v-if="canManage"
              type="button"
              class="text-xs font-bold text-primary hover:underline"
              @click="emit('edit', budget)"
            >
              Ubah
            </button>
          </div>
        </div>
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-line">
          <div
            class="h-full rounded-full"
            :class="(budget.percent ?? 0) > 100 ? 'bg-danger' : 'bg-primary'"
            :style="{ width: barWidth(budget.percent) + '%' }"
          />
        </div>
        <p
          v-if="Number(budget.remaining) < 0"
          class="mt-1.5 text-xs font-medium text-danger"
        >
          Melebihi anggaran
          {{ formatRupiah(Math.abs(Number(budget.remaining))) }}
        </p>
      </li>
    </ul>

    <div
      v-if="budgets.length"
      class="mt-6 flex items-baseline justify-between border-t border-line pt-4 text-sm"
    >
      <span class="font-bold">Total</span>
      <span class="text-xs text-muted">
        {{ formatRupiah(totals.spent) }} dari {{ formatRupiah(totals.planned) }}
      </span>
    </div>
  </BaseCard>
</template>
