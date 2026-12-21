<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { risksApi } from "@/api/risks";
import { useEventContext } from "@/composables/useEventContext";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import { RISK_LEVEL, RISK_STATUS } from "@/utils/format";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import RiskAnalysisPanel from "@/components/risks/RiskAnalysisPanel.vue";
import RiskFormModal from "@/components/risks/RiskFormModal.vue";
import RiskMatrix from "@/components/risks/RiskMatrix.vue";

const PER_PAGE = 10;

const { event, canManage } = useEventContext();
const toast = useToastStore();

const risks = ref([]);
const meta = ref({});
const summary = ref({
  total: 0,
  active_total: 0,
  status_counts: { terbuka: 0, dimitigasi: 0, ditutup: 0 },
  level_counts: { tinggi: 0, sedang: 0, rendah: 0 },
  matrix: [],
  categories: [],
});
const loading = ref(true);
const loadError = ref("");
const page = ref(1);
// Status bawaan "aktif" supaya daftar selaras dengan angka kartu dan matriks
const filters = reactive({
  q: "",
  status: "aktif",
  level: "",
  category: "",
  likelihood: null,
  impact: null,
});

const formOpen = ref(false);
const editing = ref(null);

// Analisis risiko (pemeriksaan data dan saran AI)
const analysisOpen = ref(false);
const prefill = ref(null); // isian awal formulir saat menambah dari usulan AI
const pendingTitle = ref(null); // judul usulan yang sedang ditambahkan
const added = ref([]); // judul usulan yang sudah ditambahkan
const analysisKey = ref(0); // bertambah setiap kali daftar risiko berubah

// Kelas ditulis lengkap agar terbaca oleh Tailwind
const TILE = {
  tinggi: "bg-danger-tint text-danger",
  sedang: "bg-warn-tint text-warn",
  rendah: "bg-soft text-muted",
};

const statusOptions = [
  { value: "aktif", label: "Aktif (belum ditutup)" },
  { value: "", label: "Semua status" },
  { value: "terbuka", label: "Terbuka" },
  { value: "dimitigasi", label: "Dimitigasi" },
  { value: "ditutup", label: "Ditutup" },
];
const levelOptions = [
  { value: "", label: "Semua tingkat" },
  { value: "tinggi", label: "Tinggi" },
  { value: "sedang", label: "Sedang" },
  { value: "rendah", label: "Rendah" },
];
const categoryOptions = computed(() => [
  { value: "", label: "Semua kategori" },
  ...summary.value.categories.map((category) => ({
    value: category,
    label: category,
  })),
]);

const selectedCell = computed(() =>
  filters.likelihood && filters.impact
    ? { likelihood: filters.likelihood, impact: filters.impact }
    : null,
);
const hasFilter = computed(
  () =>
    !!(
      filters.q ||
      filters.status !== "aktif" ||
      filters.level ||
      filters.category ||
      filters.likelihood
    ),
);

let requestId = 0;

async function load() {
  const current = ++requestId;
  loading.value = true;
  loadError.value = "";
  try {
    const result = await risksApi.list(event.value.event_id, {
      q: filters.q || undefined,
      status: filters.status || undefined,
      level: filters.level || undefined,
      category: filters.category || undefined,
      likelihood: filters.likelihood || undefined,
      impact: filters.impact || undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== requestId) return;
    risks.value = result.data;
    meta.value = result.meta;
    summary.value = result.summary;

    // Halaman terakhir menjadi kosong: mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value -= 1;
      return load();
    }
    // Kategori yang dipilih sudah tidak ada lagi: kembali ke "Semua kategori"
    if (
      filters.category &&
      !result.summary.categories.includes(filters.category)
    )
      filters.category = "";
  } catch (error) {
    if (current === requestId) loadError.value = apiError(error);
  } finally {
    if (current === requestId) loading.value = false;
  }
}

let timer;
watch(
  () => filters.q,
  () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      page.value = 1;
      load();
    }, 300);
  },
);
watch(
  () => [
    filters.status,
    filters.level,
    filters.category,
    filters.likelihood,
    filters.impact,
  ],
  () => {
    page.value = 1;
    load();
  },
);

function goTo(target) {
  page.value = target;
  load();
}

// Klik sel yang sama sekali lagi untuk melepas penyaringan
function selectCell(cell) {
  if (
    filters.likelihood === cell.likelihood &&
    filters.impact === cell.impact
  ) {
    filters.likelihood = null;
    filters.impact = null;
  } else {
    filters.likelihood = cell.likelihood;
    filters.impact = cell.impact;
  }
}

function resetFilters() {
  filters.q = "";
  filters.status = "aktif";
  filters.level = "";
  filters.category = "";
  filters.likelihood = null;
  filters.impact = null;
}

function openAdd() {
  editing.value = null;
  prefill.value = null;
  pendingTitle.value = null;
  formOpen.value = true;
}

function openEdit(risk) {
  if (!canManage.value) return;
  editing.value = risk;
  prefill.value = null;
  pendingTitle.value = null;
  formOpen.value = true;
}

// Dari kartu usulan AI: formulir terbuka dengan isian awal, belum ada yang tersimpan
function addFromSuggestion(suggestion) {
  editing.value = null;
  prefill.value = {
    title: suggestion.title,
    description: suggestion.reason,
    category: suggestion.category,
    likelihood: suggestion.likelihood,
    impact: suggestion.impact,
    mitigation: suggestion.mitigation,
  };
  pendingTitle.value = suggestion.title;
  formOpen.value = true;
}

function onSaved(message) {
  toast.success(message);

  if (pendingTitle.value) {
    added.value = [...added.value, pendingTitle.value];
    pendingTitle.value = null;
  }
  analysisKey.value += 1; // panel Analisis memeriksa ulang data
  load();
}

// Ditutup tanpa menyimpan: isian awal dan penanda usulan dilepas
watch(formOpen, (isOpen) => {
  if (!isOpen) {
    prefill.value = null;
    pendingTitle.value = null;
  }
});

onMounted(load);
watch(
  () => event.value?.event_id,
  () => {
    resetFilters();
    analysisOpen.value = false;
    added.value = [];
    load();
  },
);
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-extrabold">Risk assessment</h2>
      <div v-if="canManage" class="flex flex-wrap items-center gap-3">
        <BaseButton @click="analysisOpen = !analysisOpen">{{
          analysisOpen ? "Tutup analisis" : "Analisis"
        }}</BaseButton>
        <BaseButton variant="primary" @click="openAdd"
          >Tambah risiko</BaseButton
        >
      </div>
    </div>

    <!-- Analisis risiko: pemeriksaan data dan saran AI (hanya pengelola risiko) -->
    <RiskAnalysisPanel
      v-if="canManage && analysisOpen"
      :event="event"
      :refresh-key="analysisKey"
      :added="added"
      @add="addFromSuggestion"
      @close="analysisOpen = false"
    />

    <!-- Ringkasan -->
    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Risiko aktif</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ summary.active_total }}
        </p>
        <p class="mt-2.5 text-xs text-muted">
          Dari {{ summary.total }} risiko tercatat
        </p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Tingkat tinggi</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold text-danger">
          {{ summary.level_counts.tinggi }}
        </p>
        <p class="mt-2.5 text-xs text-muted">Skor 15 ke atas</p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Tingkat sedang</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold text-warn">
          {{ summary.level_counts.sedang }}
        </p>
        <p class="mt-2.5 text-xs text-muted">Skor 8 sampai 14</p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Tingkat rendah</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ summary.level_counts.rendah }}
        </p>
        <p class="mt-2.5 text-xs text-muted">Skor 7 ke bawah</p>
      </BaseCard>
    </div>

    <p v-if="loadError" class="text-center text-sm text-danger">
      {{ loadError }}
      <button type="button" class="ml-1 font-bold underline" @click="load">
        Coba lagi
      </button>
    </p>

    <div
      v-else
      class="grid items-start gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]"
    >
      <BaseCard>
        <h3 class="mb-5 text-base font-extrabold">Matriks risiko</h3>
        <RiskMatrix
          :matrix="summary.matrix"
          :selected="selectedCell"
          @select="selectCell"
        />
      </BaseCard>

      <BaseCard :padded="false" :class="loading ? 'opacity-60' : ''">
        <div class="px-6 pt-6">
          <h3 class="text-base font-extrabold">Daftar risiko</h3>

          <div class="mt-4 flex flex-wrap gap-3">
            <div class="relative w-full sm:w-56">
              <svg
                class="absolute top-1/2 left-3.5 -translate-y-1/2 text-faint"
                width="18"
                height="18"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
              >
                <circle cx="11" cy="11" r="6.5" />
                <path d="M16 16l4.5 4.5" />
              </svg>
              <input
                v-model="filters.q"
                type="search"
                placeholder="Cari risiko"
                class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
              />
            </div>
            <BaseSelect
              v-model="filters.status"
              :options="statusOptions"
              size="sm"
              class="w-44"
            />
            <BaseSelect
              v-model="filters.level"
              :options="levelOptions"
              size="sm"
              class="w-36"
            />
            <BaseSelect
              v-model="filters.category"
              :options="categoryOptions"
              size="sm"
              class="w-40"
            />
          </div>

          <div v-if="selectedCell" class="mt-3 flex items-center gap-3">
            <span
              class="rounded-full bg-primary-tint px-3.5 py-1.5 text-xs font-bold text-primary-dark"
            >
              Sel: kemungkinan {{ filters.likelihood }} x dampak
              {{ filters.impact }}
            </span>
            <button
              type="button"
              class="text-xs font-bold text-primary hover:underline"
              @click="((filters.likelihood = null), (filters.impact = null))"
            >
              Lepas
            </button>
          </div>
        </div>

        <ul
          v-if="risks.length"
          class="mt-4 divide-y divide-line border-t border-line"
        >
          <li v-for="risk in risks" :key="risk.risk_id">
            <component
              :is="canManage ? 'button' : 'div'"
              :type="canManage ? 'button' : undefined"
              class="flex w-full items-start gap-4 px-6 py-4 text-left"
              :class="canManage ? 'transition hover:bg-canvas' : ''"
              @click="openEdit(risk)"
            >
              <span
                class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl leading-none"
                :class="TILE[risk.level]"
                :title="`Skor ${risk.score}: ${RISK_LEVEL[risk.level].label}`"
              >
                <span class="text-lg font-extrabold">{{ risk.score }}</span>
                <span class="mt-0.5 text-[10px] font-bold"
                  >{{ risk.likelihood }}x{{ risk.impact }}</span
                >
              </span>

              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                  <p
                    class="font-bold"
                    :class="
                      risk.status === 'ditutup' ? 'text-faint line-through' : ''
                    "
                  >
                    {{ risk.title }}
                  </p>
                  <BasePill
                    :tone="RISK_STATUS[risk.status].tone"
                    class="h-6! text-[11px]!"
                  >
                    {{ RISK_STATUS[risk.status].label }}
                  </BasePill>
                </div>
                <p class="mt-1 text-xs text-muted">
                  <template v-if="risk.category">{{ risk.category }}</template>
                  <template v-else>Tanpa kategori</template>
                </p>
                <p
                  v-if="risk.mitigation"
                  class="mt-1.5 line-clamp-2 text-[13px] text-muted"
                >
                  <span class="font-semibold text-ink">Mitigasi:</span>
                  {{ risk.mitigation }}
                </p>
                <p v-else class="mt-1.5 text-[13px] text-faint">
                  Belum ada rencana mitigasi.
                </p>
              </div>

              <div
                class="hidden shrink-0 items-center gap-2 sm:flex"
                :title="
                  risk.owner
                    ? `Penanggung jawab: ${risk.owner.name}`
                    : 'Belum ada penanggung jawab'
                "
              >
                <BaseAvatar
                  v-if="risk.owner"
                  :name="risk.owner.name"
                  :size="28"
                />
                <span v-else class="text-xs text-faint">-</span>
              </div>
            </component>
          </li>
        </ul>

        <p
          v-if="loading && !risks.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          Memuat...
        </p>
        <div
          v-else-if="!loading && !risks.length"
          class="px-6 py-12 text-center"
        >
          <p class="text-sm text-muted">
            {{
              hasFilter
                ? "Tidak ada risiko yang cocok dengan penyaringan ini."
                : "Belum ada risiko aktif untuk event ini."
            }}
          </p>
          <button
            v-if="hasFilter"
            type="button"
            class="mt-2 text-sm font-bold text-primary hover:underline"
            @click="resetFilters"
          >
            Hapus semua filter
          </button>
          <BaseButton
            v-else-if="canManage"
            class="mt-4"
            variant="primary"
            size="sm"
            @click="openAdd"
          >
            Tambah risiko pertama
          </BaseButton>
        </div>

        <div
          v-if="meta.total"
          class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
        >
          <p class="text-[13px] text-muted">
            Menampilkan {{ meta.from }}-{{ meta.to }} dari
            {{ meta.total }} risiko
          </p>
          <div class="flex gap-2">
            <BaseButton
              size="sm"
              :disabled="page <= 1 || loading"
              @click="goTo(page - 1)"
              >Sebelumnya</BaseButton
            >
            <BaseButton
              size="sm"
              :disabled="page >= meta.last_page || loading"
              @click="goTo(page + 1)"
            >
              Berikutnya
            </BaseButton>
          </div>
        </div>
      </BaseCard>
    </div>

    <p class="text-xs leading-relaxed text-muted">
      Skor risiko = kemungkinan x dampak (skala 1 sampai 5), dihitung otomatis.
      Semua panitia dapat melihat risiko; menambah dan mengubahnya hanya untuk
      Admin, ketua, dan koordinator.
    </p>

    <RiskFormModal
      v-model="formOpen"
      :event="event"
      :risk="editing"
      :prefill="prefill"
      :categories="summary.categories"
      @saved="onSaved"
    />
  </div>
</template>
