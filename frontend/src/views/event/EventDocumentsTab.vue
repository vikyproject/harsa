<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { documentUrls, documentsApi } from "@/api/documents";
import { knowledgeApi } from "@/api/knowledge";
import { useEventContext } from "@/composables/useEventContext";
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
import IndexStatusCell from "@/components/documents/IndexStatusCell.vue";

const PER_PAGE = 10;

const { event } = useEventContext();
const auth = useAuthStore();
const toast = useToastStore();

const documents = ref([]);
const meta = ref({});
const summary = ref({ index_status_counts: { antre: 0 } });
const categories = ref([]);
const loading = ref(true);
const loadError = ref("");
const page = ref(1);
const filters = reactive({
  q: "",
  category: "",
  access_level: "",
  index_status: "",
});

const formOpen = ref(false);
const editing = ref(null);
const versionsOpen = ref(false);
const versionsTarget = ref(null);
const readOpen = ref(false);
const readTarget = ref(null);
const downloadingId = ref(null);
const indexingId = ref(null);

// Admin atau sekretaris event ini boleh mengunggah dokumen
const canUpload = computed(
  () => auth.isAdmin || event.value?.my_position === "sekretaris",
);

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

let requestId = 0;

// silent = true: memperbarui data tanpa mengosongkan tampilan (dipakai pemuat ulang otomatis)
async function load({ silent = false } = {}) {
  const current = ++requestId;
  if (!silent) {
    loading.value = true;
    loadError.value = "";
  }
  try {
    const result = await documentsApi.list({
      event_id: event.value.event_id,
      q: filters.q || undefined,
      category: filters.category || undefined,
      access_level: filters.access_level || undefined,
      index_status: filters.index_status || undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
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
    // Kategori yang dipilih sudah tidak ada lagi: kembali ke "Semua kategori"
    if (filters.category && !result.categories.includes(filters.category))
      filters.category = "";
  } catch (error) {
    if (!silent && current === requestId) loadError.value = apiError(error);
  } finally {
    if (!silent && current === requestId) loading.value = false;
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
  () => [filters.category, filters.access_level, filters.index_status],
  () => {
    page.value = 1;
    load();
  },
);

// Selama ada dokumen yang masih antre, daftar diperbarui sendiri
useIndexPolling(
  () =>
    documents.value.some((doc) => doc.index_status === "antre") ||
    (summary.value.index_status_counts?.antre ?? 0) > 0,
  () => load({ silent: true }),
);

function goTo(target) {
  page.value = target;
  load();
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
    await load({ silent: true });
  } catch (error) {
    toast.error(apiError(error));
  } finally {
    indexingId.value = null;
  }
}

function onSaved(message) {
  toast.success(message);
  load();
}

onMounted(load);
watch(
  () => event.value?.event_id,
  () => {
    page.value = 1;
    load();
  },
);
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-3">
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
      <BaseButton
        v-if="canUpload"
        class="ml-auto"
        variant="primary"
        @click="openUpload"
        >Unggah dokumen</BaseButton
      >
    </div>

    <BaseCard :padded="false" class="mt-5">
      <p v-if="loadError" class="px-6 py-10 text-center text-sm text-danger">
        {{ loadError }}
        <button type="button" class="ml-1 font-bold underline" @click="load()">
          Coba lagi
        </button>
      </p>

      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-225 text-left text-sm">
          <thead>
            <tr class="border-b border-line text-xs text-muted">
              <th class="px-6 py-4 font-medium">Dokumen</th>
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
              filters.q ||
              filters.category ||
              filters.access_level ||
              filters.index_status
                ? "Tidak ada dokumen yang cocok dengan pencarian ini."
                : "Belum ada dokumen untuk event ini."
            }}
          </p>
          <BaseButton
            v-if="
              canUpload &&
              !filters.q &&
              !filters.category &&
              !filters.access_level &&
              !filters.index_status
            "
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
      :fixed-event="event"
      :categories="categories"
      @saved="onSaved"
    />
    <DocumentVersionsModal
      v-model="versionsOpen"
      :document="versionsTarget"
      @changed="load()"
    />
    <DocumentReadModal v-model="readOpen" :document="readTarget" />
  </div>
</template>
