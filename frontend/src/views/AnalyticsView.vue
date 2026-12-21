<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { analyticsApi } from "@/api/analytics";
import { useAuthStore } from "@/stores/auth";
import { apiError } from "@/utils/errors";
import { compactRupiah } from "@/utils/chart";
import { STATUS_META, formatPercent, formatRupiah } from "@/utils/format";
import AnalyticsRisks from "@/components/analytics/AnalyticsRisks.vue";
import AnalyticsSponsors from "@/components/analytics/AnalyticsSponsors.vue";
import OverviewFinance from "@/components/analytics/OverviewFinance.vue";
import StatCard from "@/components/dashboard/StatCard.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const data = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const error = ref("");
const refreshFailed = ref(false);
const updatedAt = ref(null);
const knownYears = ref([]);

// Tahun disimpan di alamat halaman (?tahun=2026): bisa ditandai, dan tombol Kembali browser tetap bekerja
const year = computed(() => {
  const value = Number(route.query.tahun);

  return Number.isInteger(value) && value >= 2000 && value <= 2100 ? value : "";
});

const selectedYear = computed({
  get: () => year.value,
  set: (value) =>
    router.replace({ query: value ? { tahun: String(value) } : {} }),
});

const yearOptions = computed(() => {
  const years = new Set(knownYears.value);
  if (year.value) years.add(year.value);

  return [
    { value: "", label: "Semua tahun" },
    ...[...years]
      .sort((a, b) => b - a)
      .map((value) => ({ value, label: `Tahun ${value}` })),
  ];
});

let requestId = 0;

// silent = true: memperbarui tanpa mengosongkan tampilan (ganti tahun dan tombol Segarkan)
async function load({ silent = false } = {}) {
  const current = ++requestId;

  if (silent) refreshing.value = true;
  else {
    loading.value = true;
    error.value = "";
  }

  try {
    const result = await analyticsApi.overview(year.value || undefined);
    if (current !== requestId) return;

    data.value = result;
    updatedAt.value = new Date();
    refreshFailed.value = false;
    error.value = "";
    if (result.years.length) knownYears.value = result.years;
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

watch(year, () => load({ silent: !!data.value }));
onMounted(() => load());

const scopeText = computed(() =>
  data.value?.scope === "semua"
    ? "semua event organisasi"
    : "event yang kamu ikuti",
);
const periodText = computed(() =>
  year.value ? `event yang dimulai pada tahun ${year.value}` : "semua tahun",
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
const statusChips = computed(() =>
  Object.entries(data.value?.events.status_counts ?? {})
    .filter(([, count]) => count > 0)
    .map(([status, count]) => ({ status, count })),
);
const balanceNegative = computed(() => Number(finance.value?.balance) < 0);
</script>

<template>
  <div>
    <!-- Kepala -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Analytics</h1>
        <p class="mt-1 text-sm text-muted">
          <template v-if="data"
            >Ringkasan {{ scopeText }}, {{ periodText }}.</template
          >
          <template v-else
            >Analisis keuangan, sponsor, dan risiko lintas event.</template
          >
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <p v-if="refreshFailed" class="text-xs font-medium text-warn">
          Gagal menyegarkan, menampilkan data terakhir.
        </p>
        <p v-else-if="updatedText" class="text-xs text-muted">
          Diperbarui {{ updatedText }}
        </p>
        <BaseSelect
          v-model="selectedYear"
          :options="yearOptions"
          size="sm"
          class="w-44"
          aria-label="Filter tahun"
          :disabled="loading && !data"
        />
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
    <div v-if="loading && !data" class="mt-6 space-y-6" aria-busy="true">
      <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <div
          v-for="n in 4"
          :key="n"
          class="h-[120px] animate-pulse rounded-2xl bg-line/60"
        />
      </div>
      <div class="grid gap-6 xl:grid-cols-2">
        <div class="h-[420px] animate-pulse rounded-2xl bg-line/60" />
        <div class="h-[420px] animate-pulse rounded-2xl bg-line/60" />
      </div>
    </div>

    <!-- Galat -->
    <p v-else-if="error" class="mt-16 text-center text-sm text-danger">
      {{ error }}
      <button type="button" class="ml-1 font-bold underline" @click="load()">
        Coba lagi
      </button>
    </p>

    <!-- Tidak ada event -->
    <BaseCard v-else-if="data && data.events.total === 0" class="mt-6">
      <div class="py-10 text-center">
        <template v-if="year">
          <p class="text-base font-extrabold">
            Tidak ada event yang dimulai pada tahun {{ year }}
          </p>
          <p class="mx-auto mt-2 max-w-md text-sm text-muted">
            Pilih tahun lain, atau lihat semua tahun sekaligus.
          </p>
          <BaseButton class="mt-5" size="sm" @click="selectedYear = ''"
            >Lihat semua tahun</BaseButton
          >
        </template>
        <template v-else>
          <p class="text-base font-extrabold">
            Belum ada event untuk dianalisis
          </p>
          <p class="mx-auto mt-2 max-w-md text-sm text-muted">
            {{
              auth.isAdmin
                ? "Analytics terisi setelah ada event beserta data keuangan, sponsor, dan risikonya."
                : "Analytics menampilkan event yang kamu ikuti sebagai panitia. Kamu belum menjadi panitia event mana pun."
            }}
          </p>
          <RouterLink
            :to="{ name: 'events' }"
            class="mt-5 inline-block text-sm font-bold text-primary hover:underline"
          >
            Buka menu Events
          </RouterLink>
        </template>
      </div>
    </BaseCard>

    <!-- Isi -->
    <div
      v-else-if="data"
      class="mt-6 space-y-8 transition-opacity"
      :class="refreshing ? 'opacity-60' : ''"
    >
      <div class="flex flex-wrap items-center gap-2.5">
        <span class="text-sm font-bold">{{ data.events.total }} event</span>
        <BasePill
          v-for="chip in statusChips"
          :key="chip.status"
          :tone="STATUS_META[chip.status].tone"
        >
          {{ chip.count }} {{ STATUS_META[chip.status].label }}
        </BasePill>
      </div>

      <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          label="Pemasukan"
          :value="compactRupiah(finance.income_total)"
          :hint="formatRupiah(finance.income_total)"
          sub="Transaksi disetujui"
        />
        <StatCard
          label="Pengeluaran"
          :value="compactRupiah(finance.expense_total)"
          :hint="formatRupiah(finance.expense_total)"
          :sub="
            Number(finance.budget_total) > 0
              ? `Dari anggaran ${compactRupiah(finance.budget_total)}`
              : 'Belum ada anggaran'
          "
        />
        <StatCard
          label="Saldo"
          :value="compactRupiah(finance.balance)"
          :hint="formatRupiah(finance.balance)"
          sub="Pemasukan dikurangi pengeluaran"
          :tone="balanceNegative ? 'danger' : 'default'"
        />
        <StatCard
          label="Realisasi anggaran"
          :value="formatPercent(finance.realization_pct)"
          :sub="
            finance.pending_count > 0
              ? `${finance.pending_count} transaksi menunggu persetujuan`
              : 'Terhadap total anggaran'
          "
          :progress="finance.realization_pct"
          :tone="(finance.realization_pct ?? 0) > 100 ? 'danger' : 'default'"
        />
      </div>

      <section aria-labelledby="bagian-keuangan">
        <h2 id="bagian-keuangan" class="mb-4 text-xl font-extrabold">
          Keuangan
        </h2>
        <OverviewFinance :finance="finance" :year="year" />
      </section>

      <section aria-labelledby="bagian-sponsor">
        <h2 id="bagian-sponsor" class="mb-4 text-xl font-extrabold">Sponsor</h2>
        <AnalyticsSponsors :sponsors="data.sponsors" />
      </section>

      <section aria-labelledby="bagian-risiko">
        <h2 id="bagian-risiko" class="mb-4 text-xl font-extrabold">Risiko</h2>
        <AnalyticsRisks :risks="data.risks" />
      </section>

      <p class="text-xs leading-relaxed text-muted">
        Angka dihitung langsung dari data yang tercatat dan sama dengan tab
        Financial, Sponsorship, dan Risiko di tiap event. Pilihan tahun
        menyaring event menurut tanggal mulainya. Halaman ini tidak menyegarkan
        diri; tekan Segarkan untuk data terbaru.
      </p>
    </div>
  </div>
</template>
