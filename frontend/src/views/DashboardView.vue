<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { analyticsApi } from "@/api/analytics";
import { useAutoRefresh } from "@/composables/useAutoRefresh";
import { useAuthStore } from "@/stores/auth";
import { apiError } from "@/utils/errors";
import { compactRupiah } from "@/utils/chart";
import { formatPercent, formatRupiah } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import FinancePanel from "@/components/dashboard/FinancePanel.vue";
import LiveMatches from "@/components/dashboard/LiveMatches.vue";
import RiskPanel from "@/components/dashboard/RiskPanel.vue";
import RunningEvents from "@/components/dashboard/RunningEvents.vue";
import SponsorPanel from "@/components/dashboard/SponsorPanel.vue";
import StatCard from "@/components/dashboard/StatCard.vue";
import UpcomingList from "@/components/dashboard/UpcomingList.vue";

const auth = useAuthStore();

const data = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const error = ref("");
const refreshFailed = ref(false);
const updatedAt = ref(null);

let requestId = 0;

// silent = true: memperbarui tanpa mengosongkan tampilan (penyegaran otomatis dan tombol Segarkan)
async function load({ silent = false } = {}) {
  const current = ++requestId;

  if (silent) refreshing.value = true;
  else {
    loading.value = true;
    error.value = "";
  }

  try {
    const result = await analyticsApi.dashboard();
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

const hasLive = computed(() => (data.value?.live_matches?.length ?? 0) > 0);

const { reschedule } = useAutoRefresh(
  () => load({ silent: true }),
  () => (hasLive.value ? 20000 : 60000),
);

// Jedanya berubah begitu pertandingan LIVE muncul atau selesai
watch(hasLive, () => reschedule());

async function manualRefresh() {
  await load({ silent: true });
  reschedule();
}

onMounted(() => load());

const firstName = computed(() => auth.user?.name?.split(" ")[0] ?? "");
const scopeText = computed(() =>
  data.value?.scope === "semua"
    ? "semua event organisasi"
    : "event yang kamu ikuti",
);
const updatedText = computed(() =>
  updatedAt.value
    ? updatedAt.value.toLocaleTimeString("id-ID", {
        hour: "2-digit",
        minute: "2-digit",
      })
    : "",
);

const finance = computed(() => data.value?.finance);
const risks = computed(() => data.value?.risks);
const sponsors = computed(() => data.value?.sponsors);

const budgetValue = computed(() =>
  finance.value?.realization_pct === null
    ? "-"
    : formatPercent(finance.value?.realization_pct),
);
const budgetSub = computed(() =>
  Number(finance.value?.budget_total) > 0
    ? `${formatRupiah(finance.value.expense_total)} dari ${formatRupiah(finance.value.budget_total)}`
    : "Belum ada anggaran",
);
</script>

<template>
  <div class="">
    <!-- Kepala -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Dashboard</h1>
        <p class="mt-1 text-sm text-muted">
          <template v-if="firstName">Halo, {{ firstName }}. </template>Ringkasan
          {{ scopeText }}.
        </p>
      </div>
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
          :disabled="loading"
          @click="manualRefresh"
          >Segarkan</BaseButton
        >
      </div>
    </div>

    <!-- Memuat -->
    <div v-if="loading && !data" class="mt-6 space-y-6" aria-busy="true">
      <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="n in 4"
          :key="n"
          class="h-30 animate-pulse rounded-2xl bg-line/60"
        />
      </div>
      <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div class="h-105 animate-pulse rounded-2xl bg-line/60" />
        <div class="h-105 animate-pulse rounded-2xl bg-line/60" />
      </div>
    </div>

    <!-- Galat -->
    <p v-else-if="error" class="mt-16 text-center text-sm text-danger">
      {{ error }}
      <button type="button" class="ml-1 font-bold underline" @click="load()">
        Coba lagi
      </button>
    </p>

    <!-- Belum punya event -->
    <BaseCard v-else-if="data && data.events.total === 0" class="mt-6">
      <div class="py-10 text-center">
        <p class="text-base font-extrabold">
          Belum ada event untuk ditampilkan
        </p>
        <p class="mx-auto mt-2 max-w-md text-sm text-muted">
          {{
            auth.isAdmin
              ? "Buat event pertama dari menu Events, lalu tunjuk ketuanya. Ringkasan keuangan, sponsor, risiko, dan turnamen akan tampil di sini."
              : "Kamu belum menjadi panitia event mana pun. Setelah Admin atau ketua event menambahkanmu, ringkasan event itu akan tampil di sini."
          }}
        </p>
        <RouterLink
          :to="{ name: 'events' }"
          class="mt-5 inline-block text-sm font-bold text-primary hover:underline"
        >
          Buka menu Events
        </RouterLink>
      </div>
    </BaseCard>

    <!-- Isi -->
    <div v-else-if="data" class="mt-6 space-y-6">
      <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          label="Event berjalan"
          :value="data.events.status_counts.berjalan"
          :sub="`dari ${data.events.total} event`"
          :to="{ name: 'events' }"
        />
        <StatCard
          label="Anggaran terpakai"
          :value="budgetValue"
          :sub="budgetSub"
          :progress="finance.realization_pct"
          :tone="(finance.realization_pct ?? 0) > 100 ? 'danger' : 'default'"
        />
        <StatCard
          label="Nilai sponsor deal"
          :value="compactRupiah(sponsors.deal_value)"
          :hint="formatRupiah(sponsors.deal_value)"
          :sub="`${sponsors.by_status.deal.count} deal dari ${sponsors.total} kesepakatan`"
        />
        <StatCard
          label="Risiko tinggi"
          :value="risks.level_counts.tinggi"
          :sub="`dari ${risks.open_total} risiko terbuka`"
          :tone="risks.level_counts.tinggi > 0 ? 'danger' : 'default'"
        />
      </div>

      <LiveMatches v-if="hasLive" :matches="data.live_matches" />

      <div
        class="grid min-w-0 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]"
      >
        <FinancePanel class="min-w-0" :finance="finance" />
        <RunningEvents
          class="min-w-0"
          :running="data.events.running"
          :running-total="data.events.status_counts.berjalan"
        />
      </div>

      <div class="grid min-w-0 items-start gap-6 lg:grid-cols-3">
        <UpcomingList class="min-w-0" :items="data.upcoming" />
        <RiskPanel class="min-w-0" :risks="risks" />
        <SponsorPanel class="min-w-0" :sponsors="sponsors" />
      </div>
    </div>
  </div>
</template>
