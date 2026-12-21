<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { documentUrls, documentsApi } from "@/api/documents";
import { eventsApi } from "@/api/events";
import { knowledgeApi } from "@/api/knowledge";
import { useIndexPolling } from "@/composables/useIndexPolling";
import { useAuthStore } from "@/stores/auth";
import { useToastStore } from "@/stores/toast";
import { downloadFile } from "@/utils/download";
import { apiError } from "@/utils/errors";
import { DOCUMENT_ACCESS, formatDate, formatFileSize } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import DocumentFormModal from "@/components/documents/DocumentFormModal.vue";
import DocumentReadModal from "@/components/documents/DocumentReadModal.vue";
import DocumentVersionsModal from "@/components/documents/DocumentVersionsModal.vue";
import IndexAllModal from "@/components/documents/IndexAllModal.vue";
import IndexStatusCell from "@/components/documents/IndexStatusCell.vue";

const PER_PAGE = 10;

const auth = useAuthStore();
const toast = useToastStore();
const route = useRoute();

const documents = ref([]);
const meta = ref({});
const summary = ref({
  total: 0,
  index_status_counts: {
    belum: 0,
    antre: 0,
    terindeks: 0,
    gagal: 0,
    dikecualikan: 0,
  },
});
const categories = ref([]);
const events = ref([]);
const loading = ref(true);
const loadError = ref("");
const page = ref(1);
// scope: '' = semua event, 'organisasi' = dokumen tanpa event, selain itu id event
const filters = reactive({
  q: typeof route.query.q === "string" ? route.query.q : "",
  scope: "",
  category: "",
  access_level: "",
  index_status:
    typeof route.query.index_status === "string"
      ? route.query.index_status
      : "",
});

const kb = ref(null); // status Knowledge Base (jumlah dokumen, jatah harian)
const indexingId = ref(null);
const indexAllOpen = ref(false);

const formOpen = ref(false);
const editing = ref(null);
const versionsOpen = ref(false);
const versionsTarget = ref(null);
const readOpen = ref(false);
const readTarget = ref(null);
const downloadingId = ref(null);

const counts = computed(() => summary.value.index_status_counts);

const scopeOptions = computed(() => [
  { value: "", label: "Semua event" },
  { value: "organisasi", label: "Dokumen organisasi" },
  ...events.value.map((event) => ({
    value: event.event_id,
    label: event.name,
  })),
]);
const categoryOptions = computed(() => [
  { value: "", label: "Semua kategori" },
  ...categories.value.map((category) => ({ value: category, label: category })),
]);
const accessOptions = [
  { value: "", label: "Semua akses" },
  { value: "semua_pengguna", label: "Semua pengguna" },
  { value: "panitia_event", label: "Panitia event" },
  { value: "pengurus", label: "Pengurus" },
];
const indexOptions = [
  { value: "", label: "Semua status indeks" },
  { value: "terindeks", label: "Terindeks" },
  { value: "antre", label: "Antre" },
  { value: "belum", label: "Belum diindeks" },
  { value: "gagal", label: "Gagal" },
  { value: "dikecualikan", label: "Dikecualikan" },
];

// Event tempat pengguna ini boleh mengunggah: semua untuk Admin, hanya yang disekretarisinya untuk sekretaris
const uploadEvents = computed(() =>
  auth.isAdmin
    ? events.value
    : events.value.filter((event) => event.my_position === "sekretaris"),
);

const hasFilter = computed(
  () =>
    !!(
      filters.q ||
      filters.scope ||
      filters.category ||
      filters.access_level ||
      filters.index_status
    ),
);

// Dokumen yang belum atau gagal diindeks (yang akan diantrekan oleh "Indeks semua")
const waitingCount = computed(() =>
  kb.value
    ? Math.max(
        0,
        kb.value.eligible_documents -
          kb.value.indexed_documents -
          kb.value.pending_documents,
      )
    : 0,
);
const quota = computed(() => kb.value?.quota ?? null);
const quotaPercent = computed(() =>
  quota.value && quota.value.limit > 0
    ? Math.min(100, Math.round((quota.value.used / quota.value.limit) * 100))
    : 0,
);

let requestId = 0;

// silent = true: memperbarui data tanpa mengosongkan tampilan (dipakai pemuat ulang otomatis)
async function load({ silent = false } = {}) {
  const current = ++requestId;
  if (!silent) {
    loading.value = true;
    loadError.value = "";
  }
  try {
    const params = {
      q: filters.q || undefined,
      category: filters.category || undefined,
      access_level: filters.access_level || undefined,
      index_status: filters.index_status || undefined,
      page: page.value,
      per_page: PER_PAGE,
    };
    if (filters.scope === "organisasi") params.organisasi = 1;
    else if (filters.scope) params.event_id = filters.scope;

    const result = await documentsApi.list(params);
    if (current !== requestId) return;
    documents.value = result.data;
    meta.value = result.meta;
    summary.value = result.summary;
    categories.value = result.categories;

    // Halaman terakhir menjadi kosong: mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value -= 1;
      return load({ silent });
    }
    // Kategori yang dipilih sudah tidak ada di lingkup ini: kembali ke "Semua kategori"
    if (filters.category && !result.categories.includes(filters.category))
      filters.category = "";
  } catch (error) {
    if (!silent && current === requestId) loadError.value = apiError(error);
  } finally {
    if (!silent && current === requestId) loading.value = false;
  }
}

async function loadKb() {
  try {
    kb.value = await knowledgeApi.status();
  } catch {
    // panel ini hanya pelengkap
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
    filters.scope,
    filters.category,
    filters.access_level,
    filters.index_status,
  ],
  () => {
    page.value = 1;
    load();
  },
);
// Pencarian global dan notifikasi membuka halaman ini dengan ?q= atau ?index_status= (t memaksa pembacaan ulang)
watch(
  () => [route.query.q, route.query.index_status, route.query.t],
  ([q, status]) => {
    filters.q = typeof q === "string" ? q : "";
    filters.index_status = typeof status === "string" ? status : "";
  },
);

// Selama ada dokumen yang masih antre, daftar dan status diperbarui sendiri
useIndexPolling(
  () =>
    documents.value.some((doc) => doc.index_status === "antre") ||
    (counts.value.antre ?? 0) > 0,
  () => Promise.all([load({ silent: true }), loadKb()]),
);

function goTo(target) {
  page.value = target;
  load();
}

function resetFilters() {
  filters.q = "";
  filters.scope = "";
  filters.category = "";
  filters.access_level = "";
  filters.index_status = "";
}

function openUpload() {
  editing.value = null;
  formOpen.value = true;
}

function openEdit(document) {
  editing.value = document;
  formOpen.value = true;
}

function openVersions(document) {
  versionsTarget.value = document;
  versionsOpen.value = true;
}

function openRead(document) {
  readTarget.value = document;
  readOpen.value = true;
}

async function download(document) {
  downloadingId.value = document.document_id;
  try {
    await downloadFile(
      documentUrls.download(document.document_id),
      document.original_name,
    );
  } catch (error) {
    toast.error(error.message);
  } finally {
    downloadingId.value = null;
  }
}

async function indexDocument(doc) {
  indexingId.value = doc.document_id;
  try {
    await knowledgeApi.indexDocument(doc.document_id);
    toast.success("Dokumen masuk antrean pengindeksan.");
    await Promise.all([load({ silent: true }), loadKb()]);
  } catch (error) {
    toast.error(apiError(error));
  } finally {
    indexingId.value = null;
  }
}

function onIndexAllDone(queued) {
  toast.success(
    queued > 0
      ? `${queued} dokumen diantrekan untuk diindeks.`
      : "Tidak ada dokumen yang perlu diindeks.",
  );
  Promise.all([load({ silent: true }), loadKb()]);
}

function onSaved(message) {
  toast.success(message);
  load();
  loadKb();
}

onMounted(() => {
  load();
  loadKb();
  // Pilihan event untuk filter dan form; Admin mendapat semua event, pengguna lain event miliknya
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
        <h1 class="text-[28px] leading-tight font-extrabold">Dokumen</h1>
        <p class="mt-1 text-sm text-muted">
          Semua dokumen organisasi dan event
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <BaseButton
          v-if="auth.isAdmin && waitingCount > 0"
          @click="indexAllOpen = true"
        >
          Indeks semua yang belum ({{ waitingCount }})
        </BaseButton>
        <BaseButton
          v-if="auth.canUploadDocuments"
          variant="primary"
          @click="openUpload"
          >Unggah dokumen</BaseButton
        >
      </div>
    </div>

    <p
      v-if="kb && !kb.auto_index && auth.canUploadDocuments"
      class="mt-5 rounded-xl bg-warn-tint px-5 py-3.5 text-[13px] font-medium text-warn"
    >
      Pengindeksan otomatis dimatikan. Dokumen baru tidak dikirim ke Gemini
      sampai kamu menekan <strong>Indeks</strong> pada dokumen itu.
    </p>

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
          placeholder="Cari dokumen"
          class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>
      <BaseSelect
        v-model="filters.scope"
        :options="scopeOptions"
        size="sm"
        class="w-56"
      />
      <BaseSelect
        v-model="filters.category"
        :options="categoryOptions"
        size="sm"
        class="w-48"
      />
      <BaseSelect
        v-model="filters.access_level"
        :options="accessOptions"
        size="sm"
        class="w-44"
      />
      <BaseSelect
        v-model="filters.index_status"
        :options="indexOptions"
        size="sm"
        class="w-52"
      />
    </div>

    <!-- Ringkasan -->
    <div class="mt-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Total dokumen</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ summary.total }}
        </p>
        <p class="mt-2.5 text-xs text-muted">
          {{
            filters.scope === ""
              ? "Organisasi dan semua event"
              : filters.scope === "organisasi"
                ? "Dokumen organisasi"
                : "Event yang dipilih"
          }}
        </p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Terindeks AI</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ counts.terindeks }}
        </p>
        <p class="mt-2.5 text-xs text-muted">Bisa dicari di Knowledge Base</p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Antre atau gagal</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ counts.antre + counts.gagal }}
        </p>
        <p class="mt-2.5 text-xs text-muted">
          {{ counts.antre }} antre, {{ counts.gagal }} gagal
        </p>
      </BaseCard>
      <BaseCard>
        <p class="text-[13px] font-medium text-muted">Dikecualikan</p>
        <p class="mt-2 text-[26px] leading-none font-extrabold">
          {{ counts.dikecualikan }}
        </p>
        <p class="mt-2.5 text-xs text-muted">Ditandai rahasia</p>
      </BaseCard>
    </div>

    <!-- Jatah harian (Admin) -->
    <div
      v-if="quota"
      class="mt-5 rounded-2xl border border-line bg-surface px-6 py-4"
    >
      <div
        class="flex flex-wrap items-center justify-between gap-2 text-[13px]"
      >
        <p class="font-bold">Jatah pengiriman ke Gemini hari ini</p>
        <p class="text-muted">
          <template v-if="quota.limit > 0"
            >{{ quota.used }} dari {{ quota.limit }} potongan teks</template
          >
          <template v-else
            >{{ quota.used }} potongan teks (tanpa batas yang disetel)</template
          >
          &nbsp;|&nbsp; reset sekitar pukul {{ quota.reset_time }} WIB
        </p>
      </div>
      <div
        v-if="quota.limit > 0"
        class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-line"
      >
        <div
          class="h-full rounded-full"
          :class="
            quotaPercent >= 90
              ? 'bg-danger'
              : quotaPercent >= 70
                ? 'bg-warn'
                : 'bg-primary'
          "
          :style="{ width: quotaPercent + '%' }"
        />
      </div>
      <p class="mt-2 text-xs text-muted">
        Mencakup potongan dokumen yang diindeks dan pertanyaan di Knowledge
        Base. Bila jatah habis, pengindeksan menunggu otomatis sampai kuota
        direset.
      </p>
    </div>

    <BaseCard :padded="false" class="mt-5">
      <p v-if="loadError" class="px-6 py-10 text-center text-sm text-danger">
        {{ loadError }}
        <button type="button" class="ml-1 font-bold underline" @click="load()">
          Coba lagi
        </button>
      </p>

      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-255 text-left text-sm">
          <thead>
            <tr class="border-b border-line text-xs text-muted">
              <th class="px-6 py-4 font-medium">Dokumen</th>
              <th class="px-4 py-4 font-medium">Event</th>
              <th class="px-4 py-4 font-medium">Akses</th>
              <th class="px-4 py-4 font-medium">Indeks AI</th>
              <th class="px-4 py-4 font-medium">Versi</th>
              <th class="px-4 py-4 font-medium">Diperbarui</th>
              <th class="px-6 py-4 text-right font-medium">Aksi</th>
            </tr>
          </thead>
          <tbody :class="loading ? 'opacity-60' : ''">
            <tr
              v-for="doc in documents"
              :key="doc.document_id"
              class="border-b border-line align-top last:border-0"
            >
              <td class="px-6 py-3.5">
                <div class="flex items-center gap-3">
                  <svg
                    class="shrink-0 text-muted"
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="M6 3h8l4 4v14H6z" />
                    <path d="M14 3v4h4" />
                    <path v-if="!doc.has_file" d="M9 12h6M9 16h4" />
                  </svg>
                  <div class="min-w-0">
                    <p class="truncate font-bold">{{ doc.title }}</p>
                    <p class="truncate text-xs text-muted">
                      {{ doc.category }}
                      <template v-if="doc.has_file">
                        &middot; {{ formatFileSize(doc.size_bytes) }}</template
                      >
                      <template v-else> &middot; Materi tulis</template>
                    </p>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3.5">
                <RouterLink
                  v-if="doc.event"
                  :to="{
                    name: 'event-dokumen',
                    params: { id: doc.event.event_id },
                  }"
                  class="font-medium hover:underline"
                >
                  {{ doc.event.name }}
                </RouterLink>
                <span v-else class="font-bold text-primary-dark"
                  >Dokumen organisasi</span
                >
              </td>
              <td class="px-4 py-3.5 font-medium">
                {{ DOCUMENT_ACCESS[doc.access_level] }}
              </td>
              <td class="px-4 py-3.5">
                <IndexStatusCell
                  :doc="doc"
                  :busy="indexingId === doc.document_id"
                  @index="indexDocument"
                />
              </td>
              <td class="px-4 py-3.5 font-medium">
                {{ doc.has_file ? `v${doc.current_version}` : "-" }}
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap text-muted">
                {{ formatDate(doc.updated_at?.slice(0, 10)) }}
              </td>
              <td class="px-6 py-3.5 text-right whitespace-nowrap">
                <button
                  v-if="doc.has_file"
                  type="button"
                  class="mr-4 font-bold text-primary hover:underline disabled:opacity-50"
                  :disabled="downloadingId === doc.document_id"
                  @click="download(doc)"
                >
                  {{
                    downloadingId === doc.document_id ? "Mengunduh..." : "Unduh"
                  }}
                </button>
                <button
                  v-else
                  type="button"
                  class="mr-4 font-bold text-primary hover:underline"
                  @click="openRead(doc)"
                >
                  Baca
                </button>
                <button
                  v-if="doc.has_file"
                  type="button"
                  class="mr-4 font-bold text-primary hover:underline"
                  @click="openVersions(doc)"
                >
                  Versi
                </button>
                <button
                  v-if="doc.abilities?.can_manage"
                  type="button"
                  class="font-bold text-primary hover:underline"
                  @click="openEdit(doc)"
                >
                  Ubah
                </button>
              </td>
            </tr>
          </tbody>
        </table>

        <p
          v-if="loading && !documents.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          Memuat...
        </p>
        <div
          v-else-if="!loading && !documents.length"
          class="px-6 py-12 text-center"
        >
          <p class="text-sm text-muted">
            {{
              hasFilter
                ? "Tidak ada dokumen yang cocok dengan pencarian ini."
                : "Belum ada dokumen yang bisa kamu lihat."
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
            v-else-if="auth.canUploadDocuments"
            class="mt-4"
            variant="primary"
            size="sm"
            @click="openUpload"
          >
            Unggah dokumen pertama
          </BaseButton>
        </div>
      </div>

      <div
        v-if="meta.total"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
      >
        <p class="text-[13px] text-muted">
          Menampilkan {{ meta.from }}-{{ meta.to }} dari
          {{ meta.total }} dokumen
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

    <p class="mt-4 text-xs leading-relaxed text-muted">
      Dokumen berstatus Dikecualikan ditandai rahasia dan tidak dibaca oleh AI.
      Unggah, ubah, versi baru, dan pengindeksan hanya untuk Admin dan
      sekretaris. Tiap pengguna hanya melihat dokumen yang sesuai tingkat
      aksesnya.
    </p>

    <DocumentFormModal
      v-model="formOpen"
      :document="editing"
      :events="uploadEvents"
      :categories="categories"
      @saved="onSaved"
    />
    <DocumentVersionsModal
      v-model="versionsOpen"
      :document="versionsTarget"
      @changed="load()"
    />
    <DocumentReadModal v-model="readOpen" :document="readTarget" />
    <IndexAllModal
      v-model="indexAllOpen"
      :count="waitingCount"
      :reset-time="quota?.reset_time ?? ''"
      @done="onIndexAllDone"
    />
  </div>
</template>
