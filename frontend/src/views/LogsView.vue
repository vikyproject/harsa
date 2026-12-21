<script setup>
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  reactive,
  ref,
  watch,
} from "vue";
import { useRoute, useRouter } from "vue-router";
import { eventsApi } from "@/api/events";
import { logsApi } from "@/api/logs";
import { useToastStore } from "@/stores/toast";
import { downloadFile } from "@/utils/download";
import { apiError } from "@/utils/errors";
import { formatDate, formatDateTime } from "@/utils/format";
import {
  ACTION_TONE,
  actorName,
  actorSub,
  capitalize,
  localDate,
} from "@/utils/logFormat";
import StatCard from "@/components/dashboard/StatCard.vue";
import LogDetail from "@/components/logs/LogDetail.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";

const PER_PAGE = 25;
const KEYS = ["q", "category", "action", "actor_id", "event_id", "from", "to"];

const route = useRoute();
const router = useRouter();
const toast = useToastStore();

const filters = reactive({
  q: "",
  category: "",
  action: "",
  actor_id: "",
  event_id: "",
  from: "",
  to: "",
});
const qInput = ref("");
const page = ref(1);

const logs = ref([]);
const meta = ref({});
const summary = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const error = ref("");
const exporting = ref(false);
const expanded = ref([]);

const options = ref({ categories: [], actions: [], actors: [] });
const events = ref([]);

let requestId = 0;
let syncing = false;

// ---- pilihan filter
const categoryOptions = computed(() => [
  { value: "", label: "Semua kategori" },
  ...options.value.categories,
]);
const actionOptions = computed(() => [
  { value: "", label: "Semua aksi" },
  ...options.value.actions,
]);

const actorOptions = computed(() => {
  const list = options.value.actors.map((actor) => ({
    value: String(actor.user_id),
    label: actor.name,
  }));
  if (
    filters.actor_id &&
    !list.some((option) => option.value === filters.actor_id)
  ) {
    list.push({
      value: filters.actor_id,
      label: `Pengguna #${filters.actor_id}`,
    });
  }

  return [{ value: "", label: "Semua pengguna" }, ...list];
});

const eventOptions = computed(() => {
  const list = events.value.map((event) => ({
    value: String(event.event_id),
    label: event.name,
  }));
  if (
    filters.event_id &&
    !list.some((option) => option.value === filters.event_id)
  ) {
    list.push({ value: filters.event_id, label: `Event #${filters.event_id}` });
  }

  return [{ value: "", label: "Semua event" }, ...list];
});

// ---- rentang tanggal
const RANGES = [
  { label: "Hari ini", days: 1 },
  { label: "7 hari", days: 7 },
  { label: "30 hari", days: 30 },
];

function rangeDates(days) {
  const to = new Date();
  const from = new Date();
  from.setDate(to.getDate() - (days - 1));

  return { from: localDate(from), to: localDate(to) };
}

const activeRange = computed(
  () =>
    RANGES.find((range) => {
      const dates = rangeDates(range.days);

      return filters.from === dates.from && filters.to === dates.to;
    })?.days ?? null,
);

function setRange(days) {
  const dates = rangeDates(days);
  filters.from = dates.from;
  filters.to = dates.to;
}

// Tanggal awal tidak boleh melewati tanggal akhir, dan sebaliknya
function setFrom(value) {
  filters.from = value;
  if (value && filters.to && value > filters.to) filters.to = value;
}

function setTo(value) {
  filters.to = value;
  if (value && filters.from && value < filters.from) filters.from = value;
}

const hasFilter = computed(() => KEYS.some((key) => filters[key]));

function resetFilters() {
  qInput.value = "";
  for (const key of KEYS) filters[key] = "";
}

// ---- alamat halaman: semua filter dan nomor halaman tersimpan di sana
const serialize = (query) =>
  [...KEYS, "page"].map((key) => `${key}=${query[key] ?? ""}`).join("&");

function stateQuery() {
  const query = {};
  for (const key of KEYS) if (filters[key]) query[key] = String(filters[key]);
  if (page.value > 1) query.page = String(page.value);

  return query;
}

function writeRoute() {
  const query = stateQuery();
  if (serialize(query) !== serialize(route.query)) router.replace({ query });
}

async function readRoute() {
  syncing = true;
  for (const key of KEYS)
    filters[key] = typeof route.query[key] === "string" ? route.query[key] : "";
  qInput.value = filters.q;
  page.value = Math.max(1, Number(route.query.page) || 1);
  expanded.value = [];
  await nextTick(); // pengamat filter berjalan selagi syncing masih true
  syncing = false;
}

function apiParams() {
  const params = {};
  for (const key of KEYS) if (filters[key]) params[key] = filters[key];

  return params;
}

// ---- memuat data
// silent = true: memperbarui tanpa mengosongkan tampilan (tombol Segarkan)
async function load({ silent = false } = {}) {
  const current = ++requestId;

  if (silent) refreshing.value = true;
  else {
    loading.value = true;
    error.value = "";
  }

  try {
    const result = await logsApi.list({
      ...apiParams(),
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== requestId) return;

    logs.value = result.data;
    meta.value = result.meta;
    summary.value = result.summary;
    error.value = "";

    // Halaman terakhir menjadi kosong (misalnya setelah filter berubah): mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value = Math.max(1, result.meta.last_page || 1);
      writeRoute();

      return load({ silent });
    }
  } catch (e) {
    if (current === requestId) error.value = apiError(e);
  } finally {
    if (current === requestId) {
      loading.value = false;
      refreshing.value = false;
    }
  }
}

async function loadOptions() {
  logsApi
    .filters()
    .then((data) => (options.value = data))
    .catch(() => {});
  eventsApi
    .list({ per_page: 50 })
    .then((result) => (events.value = result.data))
    .catch(() => {});
}

// Kata kunci menunggu sebentar setelah pengguna berhenti mengetik
let qTimer;
watch(qInput, (value) => {
  clearTimeout(qTimer);
  qTimer = setTimeout(() => (filters.q = value.trim()), 300);
});

const filterKey = computed(() =>
  KEYS.map((key) => filters[key]).join("\u0001"),
);
watch(filterKey, () => {
  if (syncing) return;

  page.value = 1;
  expanded.value = [];
  writeRoute();
  load();
});

// Tombol Kembali, atau tautan dari halaman lain (misalnya kartu "Gagal masuk")
watch(
  () => route.query,
  async () => {
    if (
      route.name !== "logs" ||
      serialize(route.query) === serialize(stateQuery())
    )
      return;

    await readRoute();
    load();
  },
);

function goTo(target) {
  page.value = target;
  expanded.value = [];
  writeRoute();
  load();
}

// ---- baris
const isOpen = (id) => expanded.value.includes(id);

function toggle(id) {
  expanded.value = isOpen(id)
    ? expanded.value.filter((item) => item !== id)
    : [...expanded.value, id];
}

function filterByEvent(eventId) {
  filters.event_id = String(eventId);
}

const rowClass = (log) =>
  log.action === "login_failed" ? "bg-danger-tint/40" : "";

// ---- ekspor
async function exportCsv() {
  exporting.value = true;
  try {
    await downloadFile(logsApi.exportUrl(apiParams()));
    // Ekspor itu sendiri tercatat; muat ulang pelan-pelan agar baris barunya muncul
    setTimeout(() => load({ silent: true }), 800);
  } catch (e) {
    toast.error(e.message);
  } finally {
    exporting.value = false;
  }
}

onMounted(async () => {
  await readRoute();
  load();
  loadOptions();
});

onBeforeUnmount(() => clearTimeout(qTimer));

const retentionText = computed(() =>
  summary.value?.retention_days > 0
    ? `disimpan ${summary.value.retention_days} hari`
    : "disimpan selamanya",
);
const oldestText = computed(() =>
  summary.value?.oldest
    ? `Tertua ${formatDate(summary.value.oldest.slice(0, 10))}`
    : "Belum ada catatan",
);
const noLogsAtAll = computed(
  () => summary.value !== null && summary.value.total === 0,
);
</script>

<template>
  <div>
    <!-- Kepala -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Logs</h1>
        <p class="mt-1 text-sm text-muted">
          Catatan aktivitas di aplikasi. Hanya terlihat oleh Admin.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <BaseButton
          size="sm"
          :loading="refreshing"
          :disabled="loading"
          @click="load({ silent: true })"
          >Segarkan</BaseButton
        >
        <BaseButton
          size="sm"
          variant="primary"
          :loading="exporting"
          :disabled="loading || noLogsAtAll"
          @click="exportCsv"
        >
          Ekspor CSV
        </BaseButton>
      </div>
    </div>

    <!-- Ringkasan -->
    <div v-if="summary" class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
      <StatCard
        label="Aktivitas hari ini"
        :value="summary.today"
        sub="Sejak pukul 00.00"
      />
      <StatCard
        label="Total catatan"
        :value="summary.total"
        :sub="`${oldestText}, ${retentionText}`"
      />
      <StatCard
        label="Pengguna aktif"
        :value="summary.active_users_7d"
        sub="Dalam 7 hari terakhir"
      />
      <StatCard
        label="Gagal masuk"
        :value="summary.failed_logins_24h"
        sub="Dalam 24 jam terakhir. Klik untuk melihat."
        :tone="summary.failed_logins_24h > 0 ? 'danger' : 'default'"
        :to="{ name: 'logs', query: { action: 'login_failed' } }"
      />
    </div>

    <!-- Filter -->
    <div class="mt-6 flex flex-wrap gap-3">
      <div class="relative w-full sm:w-72">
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
          v-model="qInput"
          type="search"
          maxlength="100"
          placeholder="Cari deskripsi, pengguna, atau objek"
          aria-label="Cari log"
          class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>
      <BaseSelect
        v-model="filters.category"
        :options="categoryOptions"
        size="sm"
        class="w-44"
        aria-label="Kategori"
      />
      <BaseSelect
        v-model="filters.action"
        :options="actionOptions"
        size="sm"
        class="w-40"
        aria-label="Aksi"
      />
      <BaseSelect
        v-model="filters.actor_id"
        :options="actorOptions"
        size="sm"
        class="w-48"
        aria-label="Pengguna"
      />
      <BaseSelect
        v-model="filters.event_id"
        :options="eventOptions"
        size="sm"
        class="w-52"
        aria-label="Event"
      />
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-3">
      <label class="flex items-center gap-2 text-xs text-muted">
        Dari
        <input
          type="date"
          :value="filters.from"
          aria-label="Tanggal awal"
          class="h-9 rounded-[10px] border border-field bg-surface px-3 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
          @input="setFrom($event.target.value)"
        />
      </label>
      <label class="flex items-center gap-2 text-xs text-muted">
        Sampai
        <input
          type="date"
          :value="filters.to"
          aria-label="Tanggal akhir"
          class="h-9 rounded-[10px] border border-field bg-surface px-3 text-sm text-ink focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
          @input="setTo($event.target.value)"
        />
      </label>
      <button
        v-for="range in RANGES"
        :key="range.days"
        type="button"
        class="h-8 rounded-full px-3.5 text-xs font-bold transition"
        :class="
          activeRange === range.days
            ? 'bg-primary-tint text-primary-dark'
            : 'border border-line bg-surface text-muted hover:bg-canvas'
        "
        @click="setRange(range.days)"
      >
        {{ range.label }}
      </button>
      <button
        v-if="hasFilter"
        type="button"
        class="text-xs font-bold text-primary hover:underline"
        @click="resetFilters"
      >
        Hapus semua filter
      </button>
    </div>

    <!-- Tabel -->
    <BaseCard :padded="false" class="mt-5">
      <p v-if="error" class="px-6 py-10 text-center text-sm text-danger">
        {{ error }}
        <button type="button" class="ml-1 font-bold underline" @click="load()">
          Coba lagi
        </button>
      </p>

      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-205 text-left text-sm">
          <thead>
            <tr class="border-b border-line text-xs text-muted">
              <th class="w-12 py-4 pl-6 font-medium">
                <span class="sr-only">Rincian</span>
              </th>
              <th class="px-3 py-4 font-medium">Waktu</th>
              <th class="px-3 py-4 font-medium">Pengguna</th>
              <th class="px-3 py-4 font-medium">Aksi</th>
              <th class="px-3 py-4 pr-6 font-medium">Aktivitas</th>
            </tr>
          </thead>
          <tbody :class="loading || refreshing ? 'opacity-60' : ''">
            <template v-for="log in logs" :key="log.activity_log_id">
              <tr
                class="cursor-pointer border-b border-line align-top transition hover:bg-canvas"
                :class="rowClass(log)"
                @click="toggle(log.activity_log_id)"
              >
                <td class="py-3.5 pl-6">
                  <button
                    type="button"
                    class="flex size-7 items-center justify-center rounded-lg text-muted hover:bg-line/60"
                    :aria-expanded="isOpen(log.activity_log_id)"
                    :aria-label="
                      isOpen(log.activity_log_id)
                        ? 'Tutup rincian'
                        : 'Buka rincian'
                    "
                    @click.stop="toggle(log.activity_log_id)"
                  >
                    <svg
                      width="16"
                      height="16"
                      viewBox="0 0 24 24"
                      fill="none"
                      stroke="currentColor"
                      stroke-width="2"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      class="transition-transform"
                      :class="isOpen(log.activity_log_id) ? 'rotate-90' : ''"
                      aria-hidden="true"
                    >
                      <path d="M9 6l6 6-6 6" />
                    </svg>
                  </button>
                </td>
                <td class="px-3 py-3.5 whitespace-nowrap text-muted">
                  {{ formatDateTime(log.created_at) }}
                </td>
                <td class="px-3 py-3.5">
                  <p class="font-bold">{{ actorName(log) }}</p>
                  <p class="text-xs text-muted">{{ actorSub(log) }}</p>
                </td>
                <td class="px-3 py-3.5 whitespace-nowrap">
                  <BasePill :tone="ACTION_TONE[log.action] ?? 'soft'">{{
                    log.action_label
                  }}</BasePill>
                </td>
                <td class="max-w-130 px-3 py-3.5 pr-6">
                  <p class="leading-snug">{{ capitalize(log.description) }}</p>
                  <p
                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted"
                  >
                    <span>{{ log.category_label }}</span>
                    <button
                      v-if="log.event"
                      type="button"
                      class="rounded-full bg-primary-tint px-2.5 py-0.5 font-bold text-primary-dark hover:underline"
                      title="Saring log untuk event ini"
                      @click.stop="filterByEvent(log.event.event_id)"
                    >
                      {{ log.event.name ?? `Event #${log.event.event_id}` }}
                    </button>
                  </p>
                </td>
              </tr>
              <tr
                v-if="isOpen(log.activity_log_id)"
                class="border-b border-line bg-canvas"
              >
                <td colspan="5" class="px-6 py-5">
                  <LogDetail :log="log" />
                </td>
              </tr>
            </template>
          </tbody>
        </table>

        <p
          v-if="loading && !logs.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          Memuat...
        </p>
        <div
          v-else-if="!loading && !logs.length"
          class="px-6 py-12 text-center"
        >
          <template v-if="noLogsAtAll">
            <p class="text-base font-extrabold">Belum ada aktivitas tercatat</p>
            <p class="mx-auto mt-2 max-w-md text-sm text-muted">
              Catatan muncul setelah ada yang masuk, mengubah data, atau
              mengunduh dokumen.
            </p>
          </template>
          <template v-else>
            <p class="text-sm text-muted">
              Tidak ada catatan yang cocok dengan filter ini.
            </p>
            <button
              v-if="hasFilter"
              type="button"
              class="mt-2 text-sm font-bold text-primary hover:underline"
              @click="resetFilters"
            >
              Hapus semua filter
            </button>
          </template>
        </div>
      </div>

      <div
        v-if="meta.total"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
      >
        <p class="text-[13px] text-muted">
          Menampilkan {{ meta.from }}-{{ meta.to }} dari
          {{ meta.total }} catatan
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
            >Berikutnya</BaseButton
          >
        </div>
      </div>
    </BaseCard>

    <p class="mt-4 text-xs leading-relaxed text-muted">
      Catatan tidak dapat diubah atau dihapus dari aplikasi. Yang melewati masa
      simpan dihapus otomatis tiap malam, dan penghapusannya sendiri tercatat.
      Alamat IP dan perangkat dicatat untuk penelusuran keamanan. Kata sandi dan
      isi materi tidak pernah disimpan nilainya.
    </p>
  </div>
</template>
