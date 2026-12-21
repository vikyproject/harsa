<script setup>
import { ref, watch } from "vue";
import { documentUrls, documentsApi } from "@/api/documents";
import { useToastStore } from "@/stores/toast";
import { apiError, fieldErrors } from "@/utils/errors";
import { downloadFile } from "@/utils/download";
import { formatDateTime, formatFileSize } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";
import FileDropzone from "@/components/documents/FileDropzone.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  document: { type: Object, default: null },
});
const emit = defineEmits(["changed"]);

const toast = useToastStore();

const versions = ref([]);
const loading = ref(false);
const error = ref("");
const file = ref(null);
const uploading = ref(false);
const uploadError = ref("");
const downloadingId = ref(null);

const canManage = () => !!props.document?.abilities?.can_manage;

async function load() {
  loading.value = true;
  error.value = "";
  try {
    versions.value = await documentsApi.versions(props.document.document_id);
  } catch (e) {
    error.value = apiError(e);
  } finally {
    loading.value = false;
  }
}

watch(open, (isOpen) => {
  if (!isOpen || !props.document) return;
  file.value = null;
  uploadError.value = "";
  versions.value = [];
  load();
});

async function download(version) {
  downloadingId.value = version.document_version_id;
  try {
    await downloadFile(
      documentUrls.version(
        props.document.document_id,
        version.document_version_id,
      ),
      version.original_name,
    );
  } catch (e) {
    toast.error(e.message);
  } finally {
    downloadingId.value = null;
  }
}

async function upload() {
  uploadError.value = "";
  if (!file.value) {
    uploadError.value = "Pilih berkas untuk versi baru.";
    return;
  }

  uploading.value = true;
  try {
    await documentsApi.uploadVersion(props.document.document_id, file.value);
    toast.success("Versi baru diunggah.");
    file.value = null;
    emit("changed");
    await load();
  } catch (e) {
    uploadError.value = fieldErrors(e).file || apiError(e);
  } finally {
    uploading.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    title="Riwayat versi"
    :subtitle="document?.title"
    width="max-w-[640px]"
  >
    <p
      v-if="loading && !versions.length"
      class="py-6 text-center text-sm text-muted"
    >
      Memuat...
    </p>
    <p v-else-if="error" class="py-6 text-center text-sm text-danger">
      {{ error }}
    </p>

    <ul v-else class="divide-y divide-line">
      <li
        v-for="version in versions"
        :key="version.document_version_id"
        class="flex items-center gap-4 py-4 first:pt-0"
      >
        <span
          class="flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-extrabold"
          :class="
            version.is_current
              ? 'bg-primary-tint text-primary-dark'
              : 'bg-soft text-muted'
          "
        >
          v{{ version.version }}
        </span>
        <div class="min-w-0 flex-1 leading-tight">
          <p class="truncate text-sm font-bold">
            {{ version.original_name }}
            <BasePill
              v-if="version.is_current"
              tone="primary"
              class="ml-1.5 !h-6 !text-[11px]"
              >Terkini</BasePill
            >
          </p>
          <p class="mt-1 text-xs text-muted">
            {{ formatFileSize(version.size_bytes) }}
            <template v-if="version.uploader">
              &middot; {{ version.uploader.name }}</template
            >
            &middot; {{ formatDateTime(version.created_at) }}
          </p>
        </div>
        <button
          type="button"
          class="shrink-0 text-sm font-bold text-primary hover:underline disabled:opacity-50"
          :disabled="downloadingId === version.document_version_id"
          @click="download(version)"
        >
          {{
            downloadingId === version.document_version_id
              ? "Mengunduh..."
              : "Unduh"
          }}
        </button>
      </li>
    </ul>

    <!-- Unggah versi baru: hanya untuk Admin dan sekretaris -->
    <div v-if="canManage()" class="mt-6 border-t border-line pt-6">
      <h3 class="text-sm font-extrabold">Unggah versi baru</h3>
      <p class="mt-1 mb-3 text-xs text-muted">
        Versi lama tetap tersimpan dan bisa diunduh.
      </p>
      <FileDropzone v-model="file" compact :error="uploadError" />
      <div class="mt-4 flex justify-end">
        <BaseButton
          variant="primary"
          size="sm"
          :loading="uploading"
          @click="upload"
          >Unggah versi baru</BaseButton
        >
      </div>
    </div>

    <template #footer>
      <BaseButton @click="open = false">Tutup</BaseButton>
    </template>
  </BaseModal>
</template>
