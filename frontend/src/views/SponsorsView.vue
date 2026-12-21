<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { eventsApi } from "@/api/events";
import { sponsorsApi } from "@/api/sponsors";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import {
  SPONSORSHIP_STATUS,
  formatDateRange,
  formatRupiah,
} from "@/utils/format";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import BaseToggle from "@/components/ui/BaseToggle.vue";
import SponsorFormModal from "@/components/sponsors/SponsorFormModal.vue";

const PER_PAGE = 10;

const toast = useToastStore();

const sponsors = ref([]);
const meta = ref({});
const summary = ref({
  sponsor_count: 0,
  deal_count: 0,
  event_count: 0,
  total_deal_value: "0.00",
  repeat_count: 0,
});
const loading = ref(true);
const loadError = ref("");
const page = ref(1);
const filters = reactive({ q: "", event_id: "", sort: "nilai", all: false });
const events = ref([]);

const selectedId = ref(null);
const detail = ref(null);
const detailLoading = ref(false);
const detailError = ref("");

const formOpen = ref(false);
const editing = ref(null);
const deleteOpen = ref(false);
const deleting = ref(false);

const sortOptions = [
  { value: "nilai", label: "Urut: nilai terbesar" },
  { value: "event", label: "Urut: jumlah event" },
  { value: "nama", label: "Urut: nama A-Z" },
];
const eventOptions = computed(() => [
  { value: "", label: "Semua event" },
  ...events.value.map((event) => ({
    value: event.event_id,
    label: event.name,
  })),
]);
const canDelete = computed(
  () => !!detail.value && (detail.value.history ?? []).length === 0,
);

const statusTone = {
  prospek: "soft",
  dihubungi: "warn",
  deal: "primary",
  ditolak: "danger",
};
const statusLabel = Object.fromEntries(
  SPONSORSHIP_STATUS.map((status) => [status.value, status.label]),
);

let requestId = 0;
let detailRequestId = 0;
let pendingSelect = null;

async function loadDetail(id) {
  const current = ++detailRequestId;
  if (!id) {
    selectedId.value = null;
    detail.value = null;
    detailError.value = "";
    return;
  }
  selectedId.value = id;
  detailLoading.value = true;
  detailError.value = "";
  try {
    const result = await sponsorsApi.get(id);
    if (current === detailRequestId) detail.value = result;
  } catch (error) {
    if (current === detailRequestId) {
      detail.value = null;
      detailError.value = apiError(error);
    }
  } finally {
    if (current === detailRequestId) detailLoading.value = false;
  }
}

async function load() {
  const current = ++requestId;
  loading.value = true;
  loadError.value = "";
  try {
    const result = await sponsorsApi.list({
      q: filters.q || undefined,
      event_id: filters.event_id || undefined,
      sort: filters.sort,
      deal: filters.all ? undefined : 1,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== requestId) return;
    sponsors.value = result.data;
    meta.value = result.meta;
    summary.value = result.summary;

    // Halaman terakhir menjadi kosong: mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value -= 1;
      return load();
    }

    // Pilih baris: yang diminta, yang sudah terpilih, atau yang pertama
    const wanted = pendingSelect ?? selectedId.value;
    pendingSelect = null;
    const target =
      result.data.find((sponsor) => sponsor.sponsor_id === wanted) ??
      result.data[0] ??
      null;
    await loadDetail(target?.sponsor_id ?? null);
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
  () => [filters.event_id, filters.sort, filters.all],
  () => {
    page.value = 1;
    load();
  },
);

function goTo(target) {
  page.value = target;
  load();
}

function openCreate() {
  editing.value = null;
  formOpen.value = true;
}

function openEdit() {
  editing.value = detail.value;
  formOpen.value = true;
}

function onSponsorSaved(sponsor, message) {
  toast.success(message);
  pendingSelect = sponsor.sponsor_id;
  // Sponsor baru belum punya deal: tampilkan semua sponsor agar langsung terlihat
  if (!editing.value && !filters.all) {
    filters.all = true; // memicu muat ulang lewat watch di atas
    return;
  }
  load();
}

async function confirmDelete() {
  deleting.value = true;
  try {
    await sponsorsApi.remove(detail.value.sponsor_id);
    deleteOpen.value = false;
    toast.success("Sponsor dihapus.");
    selectedId.value = null;
    await load();
  } catch (error) {
    deleteOpen.value = false;
    toast.error(apiError(error));
  } finally {
    deleting.value = false;
  }
}

onMounted(() => {
  load();
  // Daftar event untuk filter; pengguna non-Admin hanya mendapat event miliknya
  eventsApi
    .list({ per_page: 50 })
    .then((result) => (events.value = result.data))
    .catch(() => {});
});
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Sponsor</h1>
        <p class="mt-1 text-sm text-muted">
          Sponsor yang pernah mendukung event organisasi
        </p>
      </div>
      <BaseButton variant="primary" @click="openCreate"
        >Tambah sponsor</BaseButton
      >
    </div>

    <!-- Pencarian dan filter -->
    <div class="mt-6 flex flex-wrap items-center gap-3">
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
          placeholder="Cari nama sponsor"
          class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>
      <BaseSelect
        v-model="filters.event_id"
        :options="eventOptions"
        size="sm"
        class="w-56"
      />
      <BaseSelect
        v-model="filters.sort"
        :options="sortOptions"
        size="sm"
        class="w-52"
      />
      <div class="flex items-center gap-2.5">
        <BaseToggle v-model="filters.all" />
        <span class="text-sm text-muted">Tampilkan semua sponsor</span>
      </div>
    </div>

    <!-- Ringkasan -->
    <div class="mt-5 grid gap-5 sm:grid-cols-3">
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Total sponsor</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ summary.sponsor_count }}
        </p>
        <p class="mt-2 text-xs text-muted">Pernah deal minimal sekali</p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Total nilai deal</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ formatRupiah(summary.total_deal_value) }}
        </p>
        <p class="mt-2 text-xs text-muted">
          Dari {{ summary.deal_count }} kesepakatan di
          {{ summary.event_count }} event
        </p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Sponsor berulang</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ summary.repeat_count }}
        </p>
        <p class="mt-2 text-xs text-muted">Mendukung lebih dari satu event</p>
      </BaseCard>
    </div>

    <p v-if="loadError" class="mt-10 text-center text-sm text-danger">
      {{ loadError }}
      <button type="button" class="ml-1 font-bold underline" @click="load">
        Coba lagi
      </button>
    </p>

    <div
      v-else
      class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]"
    >
      <!-- Daftar sponsor -->
      <BaseCard :padded="false">
        <div class="overflow-x-auto">
          <table class="w-full min-w-160 text-left text-sm">
            <thead>
              <tr class="border-b border-line text-xs text-muted">
                <th class="px-6 py-4 font-medium">Sponsor</th>
                <th class="px-4 py-4 font-medium">Event</th>
                <th class="px-4 py-4 font-medium">Total nilai deal</th>
                <th class="px-6 py-4 font-medium">Event terakhir</th>
              </tr>
            </thead>
            <tbody :class="loading ? 'opacity-60' : ''">
              <tr
                v-for="sponsor in sponsors"
                :key="sponsor.sponsor_id"
                tabindex="0"
                class="cursor-pointer border-b border-line transition last:border-0"
                :class="
                  sponsor.sponsor_id === selectedId
                    ? 'bg-primary-tint'
                    : 'hover:bg-canvas'
                "
                @click="loadDetail(sponsor.sponsor_id)"
                @keydown.enter="loadDetail(sponsor.sponsor_id)"
              >
                <td class="px-6 py-3.5">
                  <div class="flex items-center gap-3">
                    <BaseAvatar :name="sponsor.name" :size="36" />
                    <div class="min-w-0">
                      <p class="truncate font-bold">{{ sponsor.name }}</p>
                      <p
                        v-if="sponsor.contact_person"
                        class="truncate text-xs text-muted"
                      >
                        Kontak: {{ sponsor.contact_person }}
                      </p>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3.5 font-bold">
                  {{ sponsor.deal_events_count }}
                </td>
                <td class="px-4 py-3.5 font-bold">
                  {{ formatRupiah(sponsor.deal_total_value) }}
                </td>
                <td class="px-6 py-3.5 text-muted">
                  {{ sponsor.last_deal_event?.name || "-" }}
                </td>
              </tr>
            </tbody>
          </table>

          <p
            v-if="loading && !sponsors.length"
            class="px-6 py-12 text-center text-sm text-muted"
          >
            Memuat...
          </p>
          <div
            v-else-if="!loading && !sponsors.length"
            class="px-6 py-12 text-center"
          >
            <p class="text-sm text-muted">
              {{
                filters.q || filters.event_id
                  ? "Tidak ada sponsor yang cocok dengan pencarian ini."
                  : filters.all
                    ? "Belum ada sponsor. Tambahkan lewat tombol Tambah sponsor."
                    : "Belum ada sponsor yang pernah deal. Sponsor tampil di sini setelah punya kesepakatan berstatus Deal."
              }}
            </p>
            <button
              v-if="!filters.all && !filters.q && !filters.event_id"
              type="button"
              class="mt-2 text-sm font-bold text-primary hover:underline"
              @click="filters.all = true"
            >
              Tampilkan semua sponsor
            </button>
          </div>
        </div>

        <div
          v-if="meta.last_page > 1"
          class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
        >
          <p class="text-[13px] text-muted">
            Menampilkan {{ meta.from }}-{{ meta.to }} dari
            {{ meta.total }} sponsor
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

      <!-- Panel detail -->
      <BaseCard v-if="selectedId" :class="detailLoading ? 'opacity-60' : ''">
        <p v-if="detailError" class="text-sm text-danger">{{ detailError }}</p>

        <template v-else-if="detail">
          <div class="flex items-center gap-3.5">
            <BaseAvatar :name="detail.name" :size="48" />
            <div class="min-w-0">
              <h2 class="truncate text-lg font-extrabold">{{ detail.name }}</h2>
              <p class="text-xs font-medium text-muted">
                Mendukung {{ detail.deal_events_count }} event
              </p>
            </div>
          </div>

          <div class="mt-5 border-t border-line pt-5">
            <p class="text-xs font-medium text-muted">Total nilai deal</p>
            <p class="mt-1 text-2xl font-extrabold">
              {{ formatRupiah(detail.deal_total_value) }}
            </p>
          </div>

          <div class="mt-5 border-t border-line pt-5">
            <p class="text-xs font-medium text-muted">Kontak</p>
            <p
              v-if="detail.contact_person || detail.email || detail.phone"
              class="mt-1.5"
            >
              <span
                v-if="detail.contact_person"
                class="block text-sm font-bold"
                >{{ detail.contact_person }}</span
              >
              <span
                v-if="detail.email || detail.phone"
                class="block text-xs text-muted"
              >
                {{ [detail.email, detail.phone].filter(Boolean).join("  |  ") }}
              </span>
            </p>
            <p v-else class="mt-1.5 text-sm text-faint">
              Belum ada data kontak.
            </p>
            <p v-if="detail.notes" class="mt-2 text-xs text-muted">
              {{ detail.notes }}
            </p>
          </div>

          <div class="mt-5 border-t border-line pt-5">
            <h3 class="text-sm font-extrabold">Riwayat dukungan</h3>
            <p v-if="!detail.history.length" class="mt-3 text-sm text-muted">
              Belum ada kesepakatan di event mana pun.
            </p>
            <ul v-else class="mt-4 space-y-4">
              <li
                v-for="item in detail.history"
                :key="item.sponsorship_id"
                class="flex items-start gap-3"
              >
                <span
                  class="mt-1.5 size-2.5 shrink-0 rounded-full"
                  :class="item.status === 'deal' ? 'bg-primary' : 'bg-field'"
                />
                <div class="min-w-0 flex-1">
                  <p class="truncate text-sm font-bold">
                    {{ item.event?.name }}
                  </p>
                  <p class="text-xs text-muted">
                    {{ item.package_name }} &nbsp;|&nbsp;
                    {{
                      formatDateRange(
                        item.event?.start_date,
                        item.event?.end_date,
                      )
                    }}
                  </p>
                  <BasePill
                    v-if="item.status !== 'deal'"
                    :tone="statusTone[item.status]"
                    class="mt-1.5 h-6! text-[11px]!"
                  >
                    {{ statusLabel[item.status] }}
                  </BasePill>
                </div>
                <p
                  class="shrink-0 text-sm font-extrabold"
                  :class="item.status === 'deal' ? '' : 'text-faint'"
                >
                  {{ formatRupiah(item.value) }}
                </p>
              </li>
            </ul>
          </div>

          <div
            class="mt-6 flex items-center justify-between gap-3 border-t border-line pt-5"
          >
            <BaseButton @click="openEdit">Ubah sponsor</BaseButton>
            <button
              v-if="canDelete"
              type="button"
              class="text-sm font-bold text-danger hover:underline"
              @click="deleteOpen = true"
            >
              Hapus sponsor
            </button>
          </div>
        </template>

        <p v-else class="text-sm text-muted">Memuat...</p>
      </BaseCard>
    </div>

    <SponsorFormModal
      v-model="formOpen"
      :sponsor="editing"
      @saved="onSponsorSaved"
    />

    <BaseModal
      v-model="deleteOpen"
      title="Hapus sponsor?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ detail?.name }}</strong> akan dihapus dari
        daftar sponsor. Sponsor yang pernah punya kesepakatan di event mana pun
        tidak bisa dihapus.
      </p>
      <template #footer>
        <BaseButton @click="deleteOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="deleting" @click="confirmDelete"
          >Hapus</BaseButton
        >
      </template>
    </BaseModal>
  </div>
</template>
