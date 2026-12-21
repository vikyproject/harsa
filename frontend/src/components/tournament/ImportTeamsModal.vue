<script setup>
import { computed, ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { downloadFile } from "@/utils/download";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import FileDropzone from "@/components/documents/FileDropzone.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  tournament: { type: Object, required: true },
});
const emit = defineEmits(["done"]);

const step = ref("pilih"); // 'pilih' lalu 'pratinjau'
const file = ref(null);
const result = ref(null);
const checking = ref(false);
const importing = ref(false);
const downloading = ref(false);
const message = ref("");

const summary = computed(() => result.value?.summary ?? null);
const invalidRows = computed(() =>
  (result.value?.rows ?? []).filter((row) => !row.valid),
);

watch(open, (isOpen) => {
  if (!isOpen) return;
  step.value = "pilih";
  file.value = null;
  result.value = null;
  message.value = "";
});

function backToChoose() {
  step.value = "pilih";
  file.value = null;
  result.value = null;
  message.value = "";
}

async function downloadTemplate() {
  downloading.value = true;
  message.value = "";
  try {
    await downloadFile(
      tournamentsApi.teamsTemplateUrl(props.tournament.tournament_id),
      "template-import-tim.xlsx",
    );
  } catch (error) {
    message.value = error.message;
  } finally {
    downloading.value = false;
  }
}

async function check() {
  message.value = "";
  if (!file.value) {
    message.value = "Pilih berkas Excel (.xlsx) terlebih dahulu.";
    return;
  }

  checking.value = true;
  try {
    result.value = await tournamentsApi.previewTeamsImport(
      props.tournament.tournament_id,
      file.value,
    );
    step.value = "pratinjau";
  } catch (error) {
    message.value = fieldErrors(error).file || apiError(error);
  } finally {
    checking.value = false;
  }
}

async function runImport() {
  message.value = "";
  importing.value = true;
  try {
    const created = await tournamentsApi.importTeams(
      props.tournament.tournament_id,
      file.value,
    );
    emit("done", `${created.created} tim berhasil diimpor.`);
    open.value = false;
  } catch (error) {
    message.value = fieldErrors(error).file || apiError(error);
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
    width="max-w-[860px]"
  >
    <!-- Langkah 1: pilih berkas -->
    <div v-if="step === 'pilih'" class="space-y-5">
      <div
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-canvas px-5 py-4"
      >
        <p class="text-sm text-muted">
          Gunakan template agar judul kolomnya sesuai.
        </p>
        <BaseButton size="sm" :loading="downloading" @click="downloadTemplate"
          >Unduh template</BaseButton
        >
      </div>

      <div>
        <p class="mb-1.5 text-[13px] font-bold">
          Berkas Excel <span class="text-danger">*</span>
        </p>
        <FileDropzone
          v-model="file"
          :allowed="['xlsx']"
          :max-mb="2"
          types-label=".xlsx (Excel)"
          hint="Berkas .xlsx dari template. Maksimal 2 MB."
        />
      </div>

      <ul
        class="list-disc space-y-1.5 pl-5 text-[13px] leading-relaxed text-muted"
      >
        <li>
          Kolom <strong class="text-ink">Nama Tim</strong> wajib. Nama Kapten
          dan Nomor Unggulan boleh kosong.
        </li>
        <li>
          Nomor unggulan berupa angka 1 sampai 64 dan tidak boleh sama antar
          tim.
        </li>
        <li>
          Tim yang diimpor <strong class="text-ink">ditambahkan</strong> ke tim
          yang sudah terdaftar, tidak menimpanya.
        </li>
        <li>
          Berkas diperiksa dulu sebelum disimpan. Bila ada satu baris yang
          salah, tidak ada tim yang diimpor.
        </li>
        <li>Simpan dan tutup berkas di Excel sebelum memilihnya di sini.</li>
      </ul>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </div>

    <!-- Langkah 2: pratinjau -->
    <div v-else-if="result" class="space-y-5">
      <div class="grid gap-4 sm:grid-cols-4">
        <div class="rounded-xl bg-canvas px-4 py-3">
          <p class="text-xs text-muted">Baris terbaca</p>
          <p class="mt-1 text-xl font-extrabold">{{ summary.total }}</p>
        </div>
        <div class="rounded-xl bg-primary-tint px-4 py-3">
          <p class="text-xs text-primary-dark">Valid</p>
          <p class="mt-1 text-xl font-extrabold text-primary-dark">
            {{ summary.valid }}
          </p>
        </div>
        <div
          class="rounded-xl px-4 py-3"
          :class="summary.invalid ? 'bg-danger-tint' : 'bg-canvas'"
        >
          <p
            class="text-xs"
            :class="summary.invalid ? 'text-danger' : 'text-muted'"
          >
            Salah
          </p>
          <p
            class="mt-1 text-xl font-extrabold"
            :class="summary.invalid ? 'text-danger' : ''"
          >
            {{ summary.invalid }}
          </p>
        </div>
        <div class="rounded-xl bg-canvas px-4 py-3">
          <p class="text-xs text-muted">Setelah impor</p>
          <p class="mt-1 text-xl font-extrabold">
            {{ summary.after_import
            }}<span class="text-sm font-semibold text-muted">
              / {{ summary.capacity }}</span
            >
          </p>
        </div>
      </div>

      <div
        v-for="(text, index) in result.global_errors"
        :key="index"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ text }}
      </div>

      <div
        v-if="result.can_import"
        class="rounded-[10px] bg-primary-tint px-4 py-3 text-sm font-medium text-primary-dark"
      >
        Semua baris valid. {{ summary.valid }} tim akan ditambahkan ke turnamen
        ini.
      </div>
      <div
        v-else
        class="rounded-[10px] bg-warn-tint px-4 py-3 text-sm font-medium text-warn"
      >
        Berkas belum bisa diimpor.
        <template v-if="summary.invalid">
          Perbaiki {{ summary.invalid }} baris yang ditandai merah di Excel,
          simpan, lalu pilih berkasnya lagi.
        </template>
        <template v-else
          >Perbaiki masalah di atas, simpan, lalu pilih berkasnya
          lagi.</template
        >
      </div>

      <div class="max-h-85 overflow-auto rounded-xl border border-line">
        <table class="w-full min-w-160 text-left text-sm">
          <thead class="sticky top-0 bg-canvas">
            <tr class="text-xs text-muted">
              <th class="px-4 py-2.5 font-medium">Baris</th>
              <th class="px-3 py-2.5 font-medium">Nama tim</th>
              <th class="px-3 py-2.5 font-medium">Kapten</th>
              <th class="px-3 py-2.5 font-medium">Unggulan</th>
              <th class="px-4 py-2.5 font-medium">Status</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in result.rows"
              :key="row.row"
              class="border-t border-line align-top"
              :class="row.valid ? '' : 'bg-danger-tint/40'"
            >
              <td class="px-4 py-2.5 text-muted">{{ row.row }}</td>
              <td class="px-3 py-2.5 font-semibold">{{ row.name || "-" }}</td>
              <td class="px-3 py-2.5 text-muted">
                {{ row.captain_name || "-" }}
              </td>
              <td class="px-3 py-2.5 text-muted">{{ row.seed ?? "-" }}</td>
              <td class="px-4 py-2.5">
                <span v-if="row.valid" class="font-bold text-primary-dark"
                  >Valid</span
                >
                <ul v-else class="space-y-0.5">
                  <li
                    v-for="(error, index) in row.errors"
                    :key="index"
                    class="text-[13px] font-medium text-danger"
                  >
                    {{ error }}
                  </li>
                </ul>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="invalidRows.length" class="text-xs text-muted">
        Nomor di kolom Baris sama dengan nomor baris di Excel, jadi mudah
        dicari.
      </p>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </div>

    <template #footer>
      <template v-if="step === 'pilih'">
        <BaseButton @click="open = false">Batal</BaseButton>
        <BaseButton
          variant="primary"
          :loading="checking"
          :disabled="!file"
          @click="check"
          >Periksa berkas</BaseButton
        >
      </template>
      <template v-else>
        <BaseButton @click="backToChoose">Pilih berkas lain</BaseButton>
        <BaseButton
          variant="primary"
          :loading="importing"
          :disabled="!result?.can_import"
          @click="runImport"
        >
          Impor {{ summary?.valid ?? 0 }} tim
        </BaseButton>
      </template>
    </template>
  </BaseModal>
</template>
