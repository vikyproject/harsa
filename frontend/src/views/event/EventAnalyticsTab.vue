<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { analyticsApi } from "@/api/analytics";
import { useEventContext } from "@/composables/useEventContext";
import { apiError } from "@/utils/errors";
import { compactRupiah } from "@/utils/chart";
import { formatPercent, formatRupiah } from "@/utils/format";
import AnalyticsRisks from "@/components/analytics/AnalyticsRisks.vue";
import AnalyticsSponsors from "@/components/analytics/AnalyticsSponsors.vue";
import EventFinanceAnalytics from "@/components/analytics/EventFinanceAnalytics.vue";
import StatCard from "@/components/dashboard/StatCard.vue";
import BaseButton from "@/components/ui/BaseButton.vue";

const { event } = useEventContext();

const data = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const error = ref("");
const refreshFailed = ref(false);
const updatedAt = ref(null);

let requestId = 0;

// silent = true: memperbarui tanpa mengosongkan tampilan (tombol Segarkan)
async function load({ silent = false } = {}) {
  const current = ++requestId;

  if (silent) refreshing.value = true;
  else {
    loading.value = true;
    error.value = "";
  }

  try {
    const result = await analyticsApi.event(event.value.event_id);
    if (current !== requestId) return;

    data.value = result;
    updatedAt.value = new Date();
    refreshFailed.value = false;
  } catch (e) {
    if (current !== requestId) return;

    // Penyegaran yang gagal tidak menghapus data terakhir
    if (silent && data.value) refreshFailed.value = true;
    else error.value = apiError(e);
  } finally {
    if (current === requestId) {
      loading.value = false;
      refreshing.value = false;
    }
  }
}

onMounted(() => load());
watch(
  () => event.value?.event_id,
  () => {
    data.value = null;
    load();
  },
);

const summary = computed(() => data.value?.finance.summary);
const updatedText = computed(() =>
  updatedAt.value
    ? updatedAt.value.toLocaleTimeString("id-ID", {
        hour: "2-digit",
        minute: "2-digit",
      })
    : "",
);
const balanceNegative = computed(() => Number(summary.value?.balance) < 0);
const hasBudget = computed(() => Number(summary.value?.budget_total) > 0);
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-extrabold">Analytics event</h2>
      <div class="flex items-center gap-3">
        <p v-if="refreshFailed" class="text-xs font-medium text-warn">
          Gagal menyegarkan, menampilkan data terakhir.
        </p>
        <p v-else-if="updatedText" class="text-xs text-muted">
          Diperbarui {{ updatedText }}
        </p>
        <BaseButton
          size="sm"
          :loading="refreshing"
          :disabled="loading && !data"
          @click="load({ silent: true })"
        >
          Segarkan
        </BaseButton>
      </div>
    </div>

    <!-- Memuat -->
    <div v-if="loading && !data" class="mt-5 space-y-6" aria-busy="true">
      <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="n in 4"
          :key="n"
          class="h-[120px] animate-pulse rounded-2xl bg-line/60"
        />
      </div>
      <div class="grid gap-6 xl:grid-cols-2">
        <div class="h-[400px] animate-pulse rounded-2xl bg-line/60" />
        <div class="h-[400px] animate-pulse rounded-2xl bg-line/60" />
      </div>
    </div>

    <!-- Galat -->
    <p v-else-if="error" class="mt-12 text-center text-sm text-danger">
      {{ error }}
      <button type="button" class="ml-1 font-bold underline" @click="load()">
        Coba lagi
      </button>
    </p>

    <!-- Isi -->
    <div
      v-else-if="data"
      class="mt-5 space-y-8 transition-opacity"
      :class="refreshing ? 'opacity-60' : ''"
    >
      <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          label="Pemasukan"
          :value="compactRupiah(summary.income_total)"
          :hint="formatRupiah(summary.income_total)"
          sub="Transaksi disetujui"
        />
        <StatCard
          label="Pengeluaran"
          :value="compactRupiah(summary.expense_total)"
          :hint="formatRupiah(summary.expense_total)"
          :sub="
            hasBudget
              ? `Dari anggaran ${compactRupiah(summary.budget_total)}`
              : 'Belum ada anggaran'
          "
        />
        <StatCard
          label="Saldo event"
          :value="compactRupiah(summary.balance)"
          :hint="formatRupiah(summary.balance)"
          sub="Pemasukan dikurangi pengeluaran"
          :tone="balanceNegative ? 'danger' : 'default'"
        />
        <StatCard
          label="Realisasi anggaran"
          :value="formatPercent(summary.realization_pct)"
          :sub="
            summary.pending.count > 0
              ? `${summary.pending.count} transaksi menunggu persetujuan`
              : 'Terhadap total anggaran'
          "
          :progress="summary.realization_pct"
          :tone="(summary.realization_pct ?? 0) > 100 ? 'danger' : 'default'"
        />
      </div>

      <section aria-labelledby="analitik-keuangan">
        <h3 id="analitik-keuangan" class="mb-4 text-xl font-extrabold">
          Keuangan
        </h3>
        <EventFinanceAnalytics
          :finance="data.finance"
          :event-id="event.event_id"
        />
      </section>

      <section aria-labelledby="analitik-sponsor">
        <h3 id="analitik-sponsor" class="mb-4 text-xl font-extrabold">
          Sponsor
        </h3>
        <AnalyticsSponsors :sponsors="data.sponsors" :show-events="false" />
      </section>

      <section aria-labelledby="analitik-risiko">
        <h3 id="analitik-risiko" class="mb-4 text-xl font-extrabold">Risiko</h3>
        <AnalyticsRisks :risks="data.risks" :show-event="false" />
      </section>

      <p class="text-xs leading-relaxed text-muted">
        Angka dihitung langsung dari data event ini dan sama dengan tab
        Financial, Sponsorship, dan Risiko. Hanya transaksi yang sudah disetujui
        yang dihitung. Semua panitia event ini dapat melihat halaman ini.
      </p>
    </div>
  </div>
</template>
