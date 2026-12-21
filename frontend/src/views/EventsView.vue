<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { eventsApi } from "@/api/events";
import { useAuthStore } from "@/stores/auth";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import CreateEventModal from "@/components/events/CreateEventModal.vue";
import EventCard from "@/components/events/EventCard.vue";

const PER_PAGE = 12;

const auth = useAuthStore();
const toast = useToastStore();

const events = ref([]);
const meta = ref({});
const counts = ref({
  semua: 0,
  draft: 0,
  berjalan: 0,
  selesai: 0,
  dibatalkan: 0,
});
const loading = ref(false);
const loadError = ref("");
const page = ref(1);
const filters = reactive({ q: "", status: "", year: "" });
const createOpen = ref(false);

const chips = [
  { value: "", label: "Semua", key: "semua" },
  { value: "berjalan", label: "Berjalan", key: "berjalan" },
  { value: "selesai", label: "Selesai", key: "selesai" },
  { value: "draft", label: "Draft", key: "draft" },
  { value: "dibatalkan", label: "Dibatalkan", key: "dibatalkan" },
];

const yearOptions = computed(() => {
  const now = new Date().getFullYear();
  return [
    { value: "", label: "Semua tahun" },
    ...[now + 1, now, now - 1, now - 2].map((year) => ({
      value: String(year),
      label: `Tahun ${year}`,
    })),
  ];
});

const hasFilter = computed(
  () => !!(filters.q || filters.status || filters.year),
);
const showCreateCard = computed(
  () =>
    auth.isAdmin &&
    !loading.value &&
    !loadError.value &&
    page.value >= (meta.value.last_page || 1),
);

let requestId = 0;

async function load() {
  const current = ++requestId;
  loading.value = true;
  loadError.value = "";
  try {
    const result = await eventsApi.list({
      q: filters.q || undefined,
      status: filters.status || undefined,
      year: filters.year || undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== requestId) return;
    events.value = result.data;
    meta.value = result.meta;
    counts.value = result.status_counts;
  } catch (error) {
    if (current === requestId) loadError.value = apiError(error);
  } finally {
    if (current === requestId) loading.value = false;
  }
}

// Pencarian menunggu 300 ms setelah pengguna berhenti mengetik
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

// Status dan tahun langsung diterapkan
watch(
  () => [filters.status, filters.year],
  () => {
    page.value = 1;
    load();
  },
);

function goTo(target) {
  page.value = target;
  load();
}

function resetFilters() {
  filters.q = "";
  filters.status = "";
  filters.year = "";
}

function onCreated(event) {
  toast.success(`Event "${event.name}" dibuat.`);
  page.value = 1;
  load();
}

onMounted(() => {
  load();
  auth.fetchMe().catch(() => {});
});
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Events</h1>
        <p class="mt-1 text-sm text-muted">
          {{
            auth.isAdmin
              ? "Semua event organisasi"
              : "Event yang kamu ikuti sebagai panitia"
          }}
        </p>
      </div>
      <BaseButton
        v-if="auth.isAdmin"
        variant="primary"
        @click="createOpen = true"
        >Buat event</BaseButton
      >
    </div>

    <!-- Pencarian dan filter -->
    <div class="mt-6 flex flex-wrap gap-3">
      <div class="relative w-full sm:w-80">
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
          placeholder="Cari nama event"
          class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>
      <BaseSelect
        v-model="filters.year"
        :options="yearOptions"
        size="sm"
        class="w-44"
      />
    </div>

    <!-- Chip status dengan jumlah -->
    <div class="mt-4 flex flex-wrap gap-3">
      <button
        v-for="chip in chips"
        :key="chip.key"
        type="button"
        class="h-8.5 rounded-full px-4 text-[13px] transition"
        :class="
          filters.status === chip.value
            ? 'bg-primary-tint font-bold text-primary-dark'
            : 'border border-line bg-surface font-medium text-muted hover:bg-canvas'
        "
        @click="filters.status = chip.value"
      >
        {{ chip.label }} <span class="ml-1">{{ counts[chip.key] }}</span>
      </button>
    </div>

    <p v-if="loadError" class="mt-10 text-center text-sm text-danger">
      {{ loadError }}
      <button type="button" class="ml-1 font-bold underline" @click="load">
        Coba lagi
      </button>
    </p>

    <p
      v-else-if="loading && !events.length"
      class="mt-16 text-center text-sm text-muted"
    >
      Memuat...
    </p>

    <div v-else>
      <!-- Kosong: belum ada event sama sekali -->
      <div
        v-if="!events.length && !hasFilter"
        class="mt-10 rounded-2xl border border-dashed border-field px-6 py-16 text-center"
      >
        <p class="text-base font-extrabold">Belum ada event</p>
        <p class="mx-auto mt-2 max-w-md text-sm text-muted">
          {{
            auth.isAdmin
              ? "Buat event pertama, lalu tunjuk ketuanya. Ketua yang akan menyusun panitia."
              : "Kamu belum menjadi panitia event mana pun. Admin akan menambahkanmu ke event yang sesuai."
          }}
        </p>
        <BaseButton
          v-if="auth.isAdmin"
          class="mt-6"
          variant="primary"
          @click="createOpen = true"
        >
          Buat event
        </BaseButton>
      </div>

      <!-- Kosong: filter tidak cocok -->
      <div v-else-if="!events.length" class="mt-10 text-center">
        <p class="text-sm text-muted">
          Tidak ada event yang cocok dengan pencarian ini.
        </p>
        <button
          type="button"
          class="mt-2 text-sm font-bold text-primary hover:underline"
          @click="resetFilters"
        >
          Hapus semua filter
        </button>
      </div>

      <div
        v-else
        class="mt-6 grid gap-6 md:grid-cols-2 2xl:grid-cols-3"
        :class="loading ? 'opacity-60' : ''"
      >
        <EventCard
          v-for="event in events"
          :key="event.event_id"
          :event="event"
        />

        <button
          v-if="showCreateCard"
          type="button"
          class="flex min-h-65 flex-col items-center justify-center rounded-2xl border-[1.5px] border-dashed border-field p-6 text-center transition hover:bg-surface"
          @click="createOpen = true"
        >
          <span
            class="flex size-12 items-center justify-center rounded-full bg-primary-tint text-2xl font-bold text-primary"
            >+</span
          >
          <span class="mt-4 text-base font-extrabold">Buat event baru</span>
          <span class="mt-1 text-xs text-muted"
            >Hanya Admin yang dapat membuat event dan menunjuk ketuanya.</span
          >
        </button>
      </div>

      <div
        v-if="meta.last_page > 1"
        class="mt-8 flex flex-wrap items-center justify-between gap-3"
      >
        <p class="text-[13px] text-muted">
          Menampilkan {{ meta.from }}-{{ meta.to }} dari {{ meta.total }} event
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
    </div>

    <CreateEventModal v-model="createOpen" @saved="onCreated" />
  </div>
</template>
