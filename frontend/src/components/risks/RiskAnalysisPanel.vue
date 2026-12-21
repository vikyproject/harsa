<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { RouterLink } from "vue-router";
import { riskAiApi } from "@/api/riskAi";
import { useAuthStore } from "@/stores/auth";
import { apiError } from "@/utils/errors";
import { RISK_LEVEL } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BasePill from "@/components/ui/BasePill.vue";

const props = defineProps({
  event: { type: Object, required: true },
  refreshKey: { type: Number, default: 0 }, // bertambah setiap kali daftar risiko berubah
  added: { type: Array, default: () => [] }, // judul usulan yang sudah ditambahkan
});
const emit = defineEmits(["add", "close"]);

const auth = useAuthStore();

// Kelas ditulis lengkap agar terbaca oleh Tailwind
const SEVERITY = {
  danger: {
    box: "border-danger/30 bg-danger-tint",
    title: "text-danger",
    label: "Mendesak",
  },
  warn: {
    box: "border-warn/30 bg-warn-tint",
    title: "text-warn",
    label: "Perhatian",
  },
  info: { box: "border-line bg-canvas", title: "text-ink", label: "Catatan" },
};
const OVERALL = {
  mendesak: { label: "Mendesak", tone: "danger" },
  perhatian: { label: "Perlu perhatian", tone: "warn" },
  catatan: { label: "Ada catatan", tone: "soft" },
  baik: { label: "Baik", tone: "primary" },
};
const TAB_ROUTE = {
  financial: { name: "event-financial", label: "Buka tab Financial" },
  panitia: { name: "event-panitia", label: "Buka tab Panitia" },
  sponsorship: { name: "event-sponsorship", label: "Buka tab Sponsorship" },
  tournament: { name: "event-tournament", label: "Buka tab Tournament" },
};

// ---- pemeriksaan data
const insights = ref(null);
const insightsLoading = ref(true);
const insightsError = ref("");
let insightsRequest = 0;

async function loadInsights({ silent = false } = {}) {
  const current = ++insightsRequest;
  if (!silent) insightsLoading.value = true;

  try {
    const data = await riskAiApi.insights(props.event.event_id);
    if (current !== insightsRequest) return;

    insights.value = data;
    insightsError.value = "";
  } catch (error) {
    if (current === insightsRequest) insightsError.value = apiError(error);
  } finally {
    if (current === insightsRequest) insightsLoading.value = false;
  }
}

// ---- AI
const ai = ref(null); // { ready, model, quota }
const result = ref(null);
const stale = ref(false); // hasil ada, tetapi data event sudah berubah sejak itu
const statusError = ref("");
const running = ref(false);
const runError = ref("");
const retryAt = ref(null);
const now = ref(Date.now());
let ticker = null;

async function loadStatus({ keepResult = false } = {}) {
  try {
    const data = await riskAiApi.status(props.event.event_id);
    ai.value = { ready: data.ready, model: data.model, quota: data.quota };
    statusError.value = "";

    if (data.result) {
      result.value = data.result;
      stale.value = false;
    } else if (keepResult && result.value) {
      stale.value = true;
    } else {
      result.value = null;
      stale.value = false;
    }
  } catch (error) {
    statusError.value = apiError(error);
  }
}

async function analyze() {
  runError.value = "";
  retryAt.value = null;
  running.value = true;

  try {
    // Bila sudah ada hasil yang masih berlaku, ini analisis ulang paksa (memakai satu jatah)
    const data = await riskAiApi.analyze(
      props.event.event_id,
      !!result.value && !stale.value,
    );
    result.value = data;
    stale.value = false;

    if (ai.value) {
      const limit = data.meta.limit_today;
      const remaining = data.meta.remaining_today;
      ai.value = {
        ...ai.value,
        quota: {
          ...ai.value.quota,
          limit,
          remaining,
          used: limit > 0 ? limit - remaining : ai.value.quota.used,
        },
      };
    }
  } catch (error) {
    runError.value = apiError(
      error,
      "Analisis tidak dapat dijalankan saat ini. Coba lagi sebentar lagi.",
    );

    const seconds = Number(runError.value.match(/(\d+)\s*detik/)?.[1] ?? 0);
    retryAt.value = seconds > 0 ? Date.now() + seconds * 1000 : null;

    // Jatah harian habis: sinkronkan sisa jatah supaya tombol ikut nonaktif
    if (error.response?.status === 429) loadStatus({ keepResult: true });
  } finally {
    running.value = false;
  }
}

const remaining = computed(() => ai.value?.quota?.remaining ?? null);
const quotaEmpty = computed(
  () => remaining.value !== null && remaining.value <= 0,
);
const waitSeconds = computed(() =>
  retryAt.value
    ? Math.max(0, Math.ceil((retryAt.value - now.value) / 1000))
    : 0,
);
const canRun = computed(
  () =>
    !!ai.value?.ready &&
    !running.value &&
    !quotaEmpty.value &&
    waitSeconds.value === 0,
);

const buttonLabel = computed(() => {
  if (running.value) return "Menganalisis...";
  if (waitSeconds.value > 0) return `Coba lagi (${waitSeconds.value} dtk)`;

  return result.value && !stale.value ? "Analisis ulang" : "Minta saran AI";
});

const generatedAt = computed(() =>
  result.value?.meta?.generated_at
    ? new Date(result.value.meta.generated_at).toLocaleTimeString("id-ID", {
        hour: "2-digit",
        minute: "2-digit",
      })
    : "",
);

const isAdded = (suggestion) => props.added.includes(suggestion.title);

onMounted(() => {
  loadInsights();
  loadStatus();
  ticker = setInterval(() => {
    if (retryAt.value) now.value = Date.now();
  }, 1000);
});
onBeforeUnmount(() => clearInterval(ticker));

// Daftar risiko berubah: periksa ulang data, dan tandai hasil AI bila sudah tidak mutakhir
watch(
  () => props.refreshKey,
  () => {
    loadInsights({ silent: true });
    loadStatus({ keepResult: true });
  },
);
</script>

<template>
  <section
    class="rounded-2xl border border-gold/50 bg-surface"
    aria-label="Analisis risiko"
  >
    <div class="flex flex-wrap items-start justify-between gap-3 px-6 pt-5">
      <div>
        <h3 class="text-base font-extrabold">Analisis risiko</h3>
        <p class="mt-1 text-xs text-muted">
          Pemeriksaan data event dan saran risiko dari AI. Tidak ada yang
          tersimpan otomatis.
        </p>
      </div>
      <button
        type="button"
        class="text-[13px] font-bold text-primary hover:underline"
        @click="emit('close')"
      >
        Tutup
      </button>
    </div>

    <!-- 1. Pemeriksaan data -->
    <div class="px-6 pt-5 pb-6">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <h4 class="text-sm font-extrabold">Pemeriksaan data</h4>
          <BasePill v-if="insights" :tone="OVERALL[insights.overall].tone">{{
            OVERALL[insights.overall].label
          }}</BasePill>
        </div>
        <button
          type="button"
          class="text-[13px] font-bold text-primary hover:underline"
          @click="loadInsights({ silent: true })"
        >
          Periksa ulang
        </button>
      </div>
      <p class="mt-1 text-xs text-muted">
        Aturan tetap yang dihitung dari data event: hasilnya pasti dan tidak
        mengirim apa pun ke luar.
      </p>

      <div
        v-if="insightsLoading && !insights"
        class="mt-4 space-y-2"
        aria-busy="true"
      >
        <div class="h-14 animate-pulse rounded-xl bg-line/60" />
        <div class="h-14 animate-pulse rounded-xl bg-line/60" />
      </div>
      <p v-else-if="insightsError" class="mt-4 text-sm text-danger">
        {{ insightsError }}
        <button
          type="button"
          class="ml-1 font-bold underline"
          @click="loadInsights()"
        >
          Coba lagi
        </button>
      </p>
      <p
        v-else-if="insights && !insights.signals.length"
        class="mt-4 rounded-xl bg-primary-tint px-4 py-3 text-sm font-medium text-primary-dark"
      >
        Tidak ada temuan. Dari {{ insights.rules_checked }} aturan yang
        diperiksa, tidak ada yang perlu ditindaklanjuti saat ini.
      </p>
      <ul v-else-if="insights" class="mt-4 space-y-2.5">
        <li
          v-for="signal in insights.signals"
          :key="signal.key"
          class="rounded-xl border px-4 py-3.5"
          :class="SEVERITY[signal.severity].box"
        >
          <p
            class="text-sm leading-snug font-bold"
            :class="SEVERITY[signal.severity].title"
          >
            {{ signal.title }}
          </p>
          <p class="mt-1 text-[13px] leading-relaxed text-muted">
            {{ signal.detail }}
          </p>
          <RouterLink
            v-if="TAB_ROUTE[signal.tab]"
            :to="{
              name: TAB_ROUTE[signal.tab].name,
              params: { id: event.event_id },
            }"
            class="mt-2 inline-block text-[13px] font-bold text-primary hover:underline"
          >
            {{ TAB_ROUTE[signal.tab].label }}
          </RouterLink>
        </li>
      </ul>
    </div>

    <!-- 2. Saran AI -->
    <div class="border-t border-line px-6 py-6">
      <p v-if="statusError" class="text-sm text-danger">
        {{ statusError }}
        <button
          type="button"
          class="ml-1 font-bold underline"
          @click="loadStatus()"
        >
          Coba lagi
        </button>
      </p>
      <p v-else-if="!ai" class="text-sm text-muted">Memuat...</p>

      <template v-else>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h4 class="text-sm font-extrabold">Saran dari AI</h4>
            <p class="mt-1 text-xs text-muted">
              <template v-if="!ai.ready">Belum aktif di server.</template>
              <template v-else-if="remaining === null"
                >Tanpa batas harian yang disetel.</template
              >
              <template v-else
                >Sisa jatah analisis hari ini: {{ remaining }} dari
                {{ ai.quota.limit }}.</template
              >
              <template v-if="ai.model"> Model: {{ ai.model }}.</template>
            </p>
          </div>
          <BaseButton
            v-if="ai.ready"
            variant="primary"
            size="sm"
            :loading="running"
            :disabled="!canRun && !running"
            @click="analyze"
          >
            {{ buttonLabel }}
          </BaseButton>
        </div>

        <p
          v-if="!ai.ready"
          class="mt-4 rounded-xl bg-canvas px-4 py-3 text-[13px] leading-relaxed text-muted"
        >
          Saran AI belum dikonfigurasi di server, tetapi pemeriksaan data di
          atas tetap berfungsi.
          <template v-if="auth.isAdmin">
            Isi GEMINI_API_KEY dan GEMINI_RISK_MODEL (atau GEMINI_CHAT_MODEL) di
            backend/.env.
          </template>
          <template v-else>Hubungi admin organisasi.</template>
        </p>

        <p
          v-else-if="quotaEmpty"
          class="mt-4 rounded-xl bg-warn-tint px-4 py-3 text-[13px] font-medium text-warn"
        >
          Jatah analisis AI hari ini habis. Kuota direset sekitar pukul
          {{ ai.quota.reset_time }} WIB. Pemeriksaan data di atas tetap bisa
          dipakai.
        </p>

        <p
          v-if="runError"
          class="mt-4 rounded-xl bg-danger-tint px-4 py-3 text-sm text-danger"
          role="alert"
        >
          {{ runError }}
        </p>

        <!-- Sedang berjalan -->
        <div v-if="running" class="mt-5 space-y-3" aria-busy="true">
          <p class="text-sm font-medium text-muted">
            Menganalisis data event. Biasanya beberapa detik...
          </p>
          <div class="h-16 animate-pulse rounded-xl bg-line/60" />
          <div class="h-24 animate-pulse rounded-xl bg-line/60" />
          <div class="h-24 animate-pulse rounded-xl bg-line/60" />
        </div>

        <!-- Hasil -->
        <div v-else-if="result" class="mt-5 space-y-5">
          <p
            v-if="stale"
            class="rounded-xl bg-warn-tint px-4 py-3 text-[13px] font-medium text-warn"
          >
            Data event berubah sejak analisis ini dibuat, jadi sebagian saran
            mungkin sudah tidak sesuai. Jalankan analisis lagi untuk saran
            terbaru.
          </p>

          <div v-if="result.summary" class="rounded-xl bg-canvas px-5 py-4">
            <p class="text-xs font-bold tracking-wide text-muted uppercase">
              Ringkasan
            </p>
            <p class="mt-1.5 text-sm leading-relaxed">{{ result.summary }}</p>

            <template v-if="result.priorities.length">
              <p
                class="mt-4 text-xs font-bold tracking-wide text-muted uppercase"
              >
                Yang sebaiknya dikerjakan dulu
              </p>
              <ol
                class="mt-1.5 list-decimal space-y-1.5 pl-5 text-sm leading-relaxed"
              >
                <li v-for="(item, index) in result.priorities" :key="index">
                  {{ item }}
                </li>
              </ol>
            </template>
          </div>

          <div v-if="result.suggestions.length">
            <p
              class="mb-3 text-xs font-bold tracking-wide text-muted uppercase"
            >
              Usulan risiko tambahan ({{ result.suggestions.length }})
            </p>
            <ul class="space-y-3">
              <li
                v-for="suggestion in result.suggestions"
                :key="suggestion.title"
                class="rounded-xl border border-line p-4"
              >
                <div
                  class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2"
                >
                  <div class="min-w-0 flex-1">
                    <p class="font-bold">{{ suggestion.title }}</p>
                    <p class="mt-0.5 text-xs text-muted">
                      {{ suggestion.category ?? "Tanpa kategori" }}
                    </p>
                  </div>
                  <div class="flex shrink-0 items-center gap-2">
                    <span class="text-xs font-bold text-muted"
                      >K{{ suggestion.likelihood }} x D{{
                        suggestion.impact
                      }}</span
                    >
                    <BasePill :tone="RISK_LEVEL[suggestion.level].tone"
                      >Skor {{ suggestion.score }}</BasePill
                    >
                  </div>
                </div>

                <p
                  v-if="suggestion.reason"
                  class="mt-2.5 text-[13px] leading-relaxed"
                >
                  <span class="font-semibold">Alasan:</span>
                  <span class="text-muted">{{ suggestion.reason }}</span>
                </p>
                <p
                  v-if="suggestion.mitigation"
                  class="mt-1.5 text-[13px] leading-relaxed"
                >
                  <span class="font-semibold">Saran mitigasi:</span>
                  <span class="text-muted">{{ suggestion.mitigation }}</span>
                </p>

                <div class="mt-3">
                  <span
                    v-if="isAdded(suggestion)"
                    class="text-[13px] font-bold text-primary-dark"
                    >Sudah ditambahkan</span
                  >
                  <BaseButton v-else size="sm" @click="emit('add', suggestion)"
                    >Tambahkan sebagai risiko</BaseButton
                  >
                </div>
              </li>
            </ul>
          </div>
          <p v-else class="text-sm text-muted">
            AI tidak mengusulkan risiko tambahan untuk event ini.
          </p>

          <p class="text-xs text-faint">
            <template v-if="result.meta.cached"
              >Hasil tersimpan, tidak memakai jatah.</template
            >
            <template v-else>Hasil baru.</template>
            <template v-if="generatedAt">
              Dibuat pukul {{ generatedAt }}.</template
            >
          </p>
        </div>

        <p
          v-else-if="ai.ready && !quotaEmpty"
          class="mt-4 text-sm leading-relaxed text-muted"
        >
          AI membaca data event ini (anggaran, panitia, sponsor, turnamen, dan
          risiko yang sudah tercatat), lalu mengusulkan risiko yang mungkin
          belum terpikir beserta saran mitigasinya. Satu analisis memakai satu
          jatah harian.
        </p>
      </template>
    </div>

    <!-- 3. Catatan -->
    <div
      class="rounded-b-2xl border-t border-line bg-canvas px-6 py-4 text-xs leading-relaxed text-muted"
    >
      <p>
        Usulan AI adalah <strong class="text-ink">perkiraan</strong>, bukan
        penilaian pasti. Angka kemungkinan dan dampaknya perlu kamu periksa dan
        sesuaikan sebelum disimpan.
      </p>
      <details class="mt-2">
        <summary class="cursor-pointer font-bold text-primary">
          Apa yang dikirim ke AI?
        </summary>
        <div class="mt-2 space-y-1.5">
          <p>
            <strong class="text-ink">Dikirim:</strong> nama, status, lokasi, dan
            jarak hari ke tanggal mulai event; jumlah panitia per jabatan;
            persentase realisasi anggaran serta nama dan porsi persen tiap
            kategori anggaran; jumlah sponsor per status dan nilai deal sebagai
            persen dari anggaran; jumlah turnamen, nama gim, dan jumlah tim;
            daftar risiko yang sudah tercatat; dan judul temuan pemeriksaan data
            di atas.
          </p>
          <p>
            <strong class="text-ink">Tidak dikirim:</strong> nama atau email
            orang, nominal rupiah, nama sponsor, dan nama tim. Email dan nomor
            telepon yang terlanjur diketik di nama event atau judul risiko
            disamarkan.
          </p>
          <p>
            Bila server memakai kuota gratis Gemini, Google dapat memakai isi
            yang dikirim untuk mengembangkan produknya.
          </p>
        </div>
      </details>
    </div>
  </section>
</template>
