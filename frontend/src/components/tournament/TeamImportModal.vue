<script setup>
import { ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { apiError } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean, default: false });
const props = defineProps({
  tournament: { type: Object, required: true },
});
const emit = defineEmits(["saved"]);

const MAX_BYTES = 2 * 1024 * 1024;
const file = ref(null);
const preview = ref(null);
const loadingPreview = ref(false);
const importing = ref(false);
const downloading = ref(false);
const message = ref("");

watch(open, (isOpen) => {
  if (!isOpen) return;
  file.value = null;
  preview.value = null;
  message.value = "";
});

function chooseFile(event) {
  message.value = "";
  preview.value = null;
  const chosen = event.target.files?.[0] ?? null;
  event.target.value = "";
  file.value = null;
  if (!chosen) return;

  if (!chosen.name.toLowerCase().endsWith(".xlsx")) {
    message.value = "Berkas harus berformat .xlsx.";
    return;
  }
  if (chosen.size > MAX_BYTES) {
    message.value = "Ukuran berkas maksimal 2 MB.";
    return;
  }

  file.value = chosen;
}

async function downloadTemplate() {
  downloading.value = true;
  message.value = "";
  try {
    const response = await tournamentsApi.downloadTeamTemplate(
      props.tournament.tournament_id,
    );
    const url = URL.createObjectURL(response.data);
    const link = document.createElement("a");
    link.href = url;
    link.download = "template-import-tim.xlsx";
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 0);
  } catch (error) {
    message.value = apiError(error, "Template gagal diunduh.");
  } finally {
    downloading.value = false;
  }
}

async function showPreview() {
  if (!file.value) {
    message.value = "Pilih berkas Excel (.xlsx) terlebih dahulu.";
    return;
  }

  loadingPreview.value = true;
  message.value = "";
  preview.value = null;
  try {
    preview.value = await tournamentsApi.previewTeamImport(
      props.tournament.tournament_id,
      file.value,
    );
  } catch (error) {
    message.value = apiError(error);
  } finally {
    loadingPreview.value = false;
  }
}

async function importFile() {
  if (!file.value || !preview.value?.can_import) return;

  importing.value = true;
  message.value = "";
  try {
    const result = await tournamentsApi.importTeams(
      props.tournament.tournament_id,
      file.value,
    );
    emit("saved", `${result.created} tim berhasil diimpor.`);
    open.value = false;
  } catch (error) {
    message.value = apiError(error);
  } finally {
    importing.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    title="Import tim dari Excel"
    :subtitle="tournament.name"
    width="max-w-[800px]"
  >
    <div class="space-y-5">
      <div
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-canvas p-4"
      >
        <p class="text-sm text-muted">
          Gunakan template agar judul kolom dan format data sesuai.
        </p>
        <BaseButton
          size="sm"
          :loading="downloading"
          @click="downloadTemplate"
        >
          Unduh template
        </BaseButton>
      </div>

      <label class="block">
        <span class="mb-2 block text-[13px] font-bold">Berkas Excel</span>
        <input
          type="file"
          accept=".xlsx"
          class="block w-full rounded-xl border border-field bg-surface px-4 py-3 text-sm file:mr-4 file:rounded-lg file:border-0 file:bg-primary-tint file:px-3 file:py-2 file:font-bold file:text-primary-dark"
          @change="chooseFile"
        />
        <span class="mt-1.5 block text-xs text-muted">
          Format .xlsx, maksimal 2 MB.
        </span>
      </label>

      <div
        v-if="file"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line px-4 py-3 text-sm"
      >
        <span class="truncate font-semibold">{{ file.name }}</span>
        <BaseButton
          size="sm"
          variant="primary"
          :loading="loadingPreview"
          @click="showPreview"
        >
          Pratinjau
        </BaseButton>
      </div>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>

      <section v-if="preview" class="space-y-3" aria-live="polite">
        <div class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
          <div class="rounded-xl bg-canvas p-3">
            <p class="text-xs text-muted">Total baris</p>
            <p class="mt-1 font-extrabold">{{ preview.summary.total }}</p>
          </div>
          <div class="rounded-xl bg-primary-tint p-3">
            <p class="text-xs text-primary-dark">Valid</p>
            <p class="mt-1 font-extrabold text-primary-dark">
              {{ preview.summary.valid }}
            </p>
          </div>
          <div class="rounded-xl bg-danger-tint p-3">
            <p class="text-xs text-danger">Bermasalah</p>
            <p class="mt-1 font-extrabold text-danger">
              {{ preview.summary.invalid }}
            </p>
          </div>
          <div class="rounded-xl bg-canvas p-3">
            <p class="text-xs text-muted">Tim setelah impor</p>
            <p class="mt-1 font-extrabold">
              {{ preview.summary.after_import }} / {{ preview.summary.capacity }}
            </p>
          </div>
        </div>

        <p
          v-for="(error, index) in preview.global_errors"
          :key="`global-${index}`"
          class="rounded-lg bg-danger-tint px-3 py-2 text-sm text-danger"
        >
          {{ error }}
        </p>

        <div class="max-h-72 overflow-auto rounded-xl border border-line">
          <table class="w-full min-w-[620px] border-collapse text-left text-sm">
            <thead class="sticky top-0 bg-canvas text-xs text-muted">
              <tr>
                <th class="px-3 py-2.5 font-bold">Baris</th>
                <th class="px-3 py-2.5 font-bold">Nama tim</th>
                <th class="px-3 py-2.5 font-bold">Kapten</th>
                <th class="px-3 py-2.5 font-bold">Unggulan</th>
                <th class="px-3 py-2.5 font-bold">Hasil</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in preview.rows"
                :key="row.row"
                class="border-t border-line align-top"
              >
                <td class="px-3 py-2.5">{{ row.row }}</td>
                <td class="px-3 py-2.5">{{ row.name || "—" }}</td>
                <td class="px-3 py-2.5">{{ row.captain_name || "—" }}</td>
                <td class="px-3 py-2.5">{{ row.seed ?? "—" }}</td>
                <td class="px-3 py-2.5">
                  <span
                    :class="
                      row.valid
                        ? 'font-semibold text-primary-dark'
                        : 'font-semibold text-danger'
                    "
                  >
                    {{ row.valid ? "Siap diimpor" : row.errors.join(" ") }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <template #footer>
      <BaseButton @click="open = false">Tutup</BaseButton>
      <BaseButton
        variant="primary"
        :disabled="!preview?.can_import"
        :loading="importing"
        @click="importFile"
      >
        Import {{ preview?.summary.valid ?? "" }} tim
      </BaseButton>
    </template>
  </BaseModal>
</template>
