<script setup>
import { computed, reactive, ref, watch } from "vue";
import { documentsApi } from "@/api/documents";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import BaseToggle from "@/components/ui/BaseToggle.vue";
import FileDropzone from "@/components/documents/FileDropzone.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  document: { type: Object, default: null }, // kosong = dokumen baru, terisi = ubah
  fixedEvent: { type: Object, default: null }, // event tetap (dari halaman event)
  events: { type: Array, default: () => [] }, // pilihan event (halaman semua event)
  categories: { type: Array, default: () => [] }, // kategori yang sudah ada, untuk saran
});
const emit = defineEmits(["saved"]);

const DEFAULT_CATEGORIES = [
  "Proposal",
  "Surat",
  "Kontrak",
  "Rundown",
  "Keuangan",
  "Notulen",
  "SOP",
  "Panduan",
  "LPJ",
  "Template",
  "Lainnya",
];
const ACCESS = [
  {
    value: "semua_pengguna",
    title: "Semua pengguna",
    desc: "Semua akun yang sudah login",
  },
  {
    value: "panitia_event",
    title: "Panitia event",
    desc: "Anggota event ini saja",
  },
  {
    value: "pengurus",
    title: "Pengurus",
    desc: "Admin, ketua, sekretaris, dan bendahara",
  },
];

const isEdit = computed(() => !!props.document);
const isMateri = computed(() => isEdit.value && !props.document.has_file);

const source = ref("berkas"); // 'berkas' atau 'materi' (hanya saat dokumen baru)
const file = ref(null);
const form = reactive({
  event_id: "",
  category: "",
  title: "",
  description: "",
  access_level: "panitia_event",
  is_confidential: false,
  content_text: "",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);
const loadingDetail = ref(false);
const deleteOpen = ref(false);
const deleting = ref(false);

const hasEvent = computed(() => {
  if (isEdit.value) return props.document.event_id !== null;
  return !!(props.fixedEvent || form.event_id);
});

const eventLabel = computed(() => {
  if (isEdit.value)
    return props.document.event?.name ?? "Dokumen organisasi (tanpa event)";
  return props.fixedEvent?.name ?? "";
});

const eventOptions = computed(() => [
  { value: "", label: "Dokumen organisasi (tanpa event)" },
  ...props.events.map((event) => ({
    value: event.event_id,
    label: event.name,
  })),
]);

const categorySuggestions = computed(() => [
  ...new Set([...props.categories, ...DEFAULT_CATEGORIES]),
]);

watch(open, async (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  file.value = null;
  source.value = "berkas";

  if (props.document) {
    Object.assign(form, {
      event_id: props.document.event_id ?? "",
      category: props.document.category,
      title: props.document.title,
      description: props.document.description ?? "",
      access_level: props.document.access_level,
      is_confidential: props.document.is_confidential,
      content_text: "",
    });
    // Isi materi tidak ikut di daftar, jadi diambil dari halaman detail
    if (!props.document.has_file) {
      loadingDetail.value = true;
      try {
        const detail = await documentsApi.get(props.document.document_id);
        form.content_text = detail.content_text ?? "";
      } catch (error) {
        message.value = apiError(error);
      } finally {
        loadingDetail.value = false;
      }
    }
  } else {
    Object.assign(form, {
      event_id: "",
      category: "",
      title: "",
      description: "",
      access_level: props.fixedEvent ? "panitia_event" : "pengurus",
      is_confidential: false,
      content_text: "",
    });
  }
});

// Dokumen organisasi tidak bisa dibatasi untuk panitia event
watch(hasEvent, (value) => {
  if (!value && form.access_level === "panitia_event")
    form.access_level = "pengurus";
});

function validate() {
  const found = {};
  if (!form.title.trim()) found.title = "Judul dokumen wajib diisi.";
  if (!form.category.trim()) found.category = "Kategori wajib diisi.";
  if (!isEdit.value) {
    if (source.value === "berkas" && !file.value)
      found.file = "Pilih berkas, atau tulis isi materi.";
    if (source.value === "materi" && !form.content_text.trim())
      found.content_text = "Isi materi tidak boleh kosong.";
  } else if (isMateri.value && !form.content_text.trim()) {
    found.content_text = "Isi materi tidak boleh kosong.";
  }
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  try {
    if (isEdit.value) {
      const payload = {
        title: form.title.trim(),
        category: form.category.trim(),
        description: form.description.trim() || null,
        access_level: form.access_level,
        is_confidential: form.is_confidential,
      };
      if (isMateri.value) payload.content_text = form.content_text;
      await documentsApi.update(props.document.document_id, payload);
      emit("saved", "Dokumen diperbarui.");
    } else {
      const data = new FormData();
      const eventId = props.fixedEvent?.event_id ?? form.event_id;
      if (eventId) data.append("event_id", eventId);
      data.append("category", form.category.trim());
      data.append("title", form.title.trim());
      if (form.description.trim())
        data.append("description", form.description.trim());
      data.append("access_level", form.access_level);
      data.append("is_confidential", form.is_confidential ? "1" : "0");
      if (source.value === "berkas") data.append("file", file.value);
      else data.append("content_text", form.content_text);

      await documentsApi.create(data);
      emit(
        "saved",
        source.value === "berkas" ? "Dokumen diunggah." : "Materi disimpan.",
      );
    }
    open.value = false;
  } catch (error) {
    const perField = fieldErrors(error);
    if (Object.keys(perField).length) errors.value = perField;
    else message.value = apiError(error);
  } finally {
    loading.value = false;
  }
}

async function confirmDelete() {
  deleting.value = true;
  try {
    await documentsApi.remove(props.document.document_id);
    deleteOpen.value = false;
    open.value = false;
    emit("saved", "Dokumen dihapus.");
  } catch (error) {
    deleteOpen.value = false;
    message.value = fieldErrors(error).document || apiError(error);
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="isEdit ? 'Ubah dokumen' : 'Unggah dokumen'"
    :subtitle="eventLabel || 'Dokumen organisasi atau event'"
    width="max-w-[720px]"
  >
    <form
      id="document-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <!-- Sumber dokumen: hanya untuk dokumen baru -->
      <div v-if="!isEdit">
        <p class="mb-1.5 text-[13px] font-bold">
          Sumber dokumen <span class="text-danger">*</span>
        </p>
        <div class="grid grid-cols-2 gap-3" role="radiogroup">
          <button
            type="button"
            role="radio"
            :aria-checked="source === 'berkas'"
            class="h-12 rounded-xl border-2 text-sm transition"
            :class="
              source === 'berkas'
                ? 'border-primary bg-primary-tint font-bold text-primary-dark'
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="source = 'berkas'"
          >
            Unggah berkas
          </button>
          <button
            type="button"
            role="radio"
            :aria-checked="source === 'materi'"
            class="h-12 rounded-xl border-2 text-sm transition"
            :class="
              source === 'materi'
                ? 'border-primary bg-primary-tint font-bold text-primary-dark'
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="source = 'materi'"
          >
            Tulis materi
          </button>
        </div>
      </div>

      <!-- Event: dipilih (halaman semua event), tetap (halaman event), atau teks saat mengubah -->
      <BaseSelect
        v-if="!isEdit && !fixedEvent"
        v-model="form.event_id"
        label="Event"
        :options="eventOptions"
        :error="errors.event_id"
        hint="Pilih event bila dokumen milik event tertentu."
      />

      <div v-if="!isEdit && source === 'berkas'">
        <p class="mb-1.5 text-[13px] font-bold">
          Berkas <span class="text-danger">*</span>
        </p>
        <FileDropzone v-model="file" :error="errors.file" />
      </div>

      <div
        v-if="isEdit && !isMateri"
        class="rounded-xl bg-canvas px-5 py-4 text-[13px] text-muted"
      >
        <p class="font-bold text-ink">{{ document.original_name }}</p>
        <p class="mt-1">
          Berkas tidak diganti dari sini. Untuk mengunggah berkas baru, pakai
          tombol <strong>Versi</strong> di daftar dokumen; versi lama tetap
          tersimpan.
        </p>
      </div>

      <div class="grid gap-5 sm:grid-cols-2">
        <BaseInput
          v-model="form.title"
          label="Judul dokumen"
          placeholder="Contoh: Proposal Turnamen"
          required
          :error="errors.title"
        />
        <div>
          <BaseInput
            v-model="form.category"
            label="Kategori"
            list="document-categories"
            placeholder="Contoh: Proposal, SOP"
            autocomplete="off"
            required
            :error="errors.category"
          />
          <datalist id="document-categories">
            <option
              v-for="item in categorySuggestions"
              :key="item"
              :value="item"
            />
          </datalist>
        </div>
      </div>

      <BaseInput
        v-model="form.description"
        label="Deskripsi"
        multiline
        :rows="2"
        placeholder="Keterangan singkat tentang isi dokumen"
        :error="errors.description"
      />

      <BaseInput
        v-if="(!isEdit && source === 'materi') || isMateri"
        v-model="form.content_text"
        label="Isi materi"
        multiline
        :rows="9"
        required
        :disabled="loadingDetail"
        :placeholder="
          loadingDetail
            ? 'Memuat isi materi...'
            : 'Tulis SOP, FAQ, atau panduan di sini'
        "
        :error="errors.content_text"
      />

      <div>
        <p class="mb-1.5 text-[13px] font-bold">
          Tingkat akses <span class="text-danger">*</span>
        </p>
        <div class="grid gap-3 sm:grid-cols-3" role="radiogroup">
          <button
            v-for="item in ACCESS"
            :key="item.value"
            type="button"
            role="radio"
            :aria-checked="form.access_level === item.value"
            :disabled="item.value === 'panitia_event' && !hasEvent"
            class="rounded-xl border-2 p-4 text-left transition disabled:cursor-not-allowed disabled:bg-canvas disabled:opacity-60"
            :class="
              form.access_level === item.value
                ? 'border-primary bg-primary-tint'
                : 'border-field bg-surface hover:bg-canvas'
            "
            @click="form.access_level = item.value"
          >
            <span class="flex items-center gap-2 text-sm font-bold">
              <span
                class="flex size-4 shrink-0 items-center justify-center rounded-full border-2"
                :class="
                  form.access_level === item.value
                    ? 'border-primary'
                    : 'border-field'
                "
              >
                <span
                  v-if="form.access_level === item.value"
                  class="size-2 rounded-full bg-primary"
                />
              </span>
              {{ item.title }}
            </span>
            <span class="mt-2 block text-xs leading-relaxed text-muted">
              {{
                item.value === "panitia_event" && !hasEvent
                  ? "Perlu memilih event terlebih dahulu"
                  : item.desc
              }}
            </span>
          </button>
        </div>
        <p v-if="errors.access_level" class="mt-1.5 text-xs text-danger">
          {{ errors.access_level }}
        </p>
      </div>

      <div
        class="flex items-center gap-4 rounded-xl border border-line bg-canvas p-4"
      >
        <BaseToggle v-model="form.is_confidential" />
        <div>
          <p class="text-sm font-bold">Tandai rahasia</p>
          <p class="text-xs text-muted">
            Dokumen rahasia tidak dibaca dan tidak diindeks oleh AI.
          </p>
        </div>
      </div>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </form>

    <template #footer>
      <button
        v-if="isEdit"
        type="button"
        class="mr-auto self-center text-sm font-bold text-danger hover:underline"
        @click="deleteOpen = true"
      >
        Hapus dokumen
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="document-form"
        variant="primary"
        :loading="loading"
        :disabled="loadingDetail"
      >
        {{
          isEdit
            ? "Simpan perubahan"
            : source === "berkas"
              ? "Unggah dokumen"
              : "Simpan materi"
        }}
      </BaseButton>
    </template>

    <BaseModal
      v-model="deleteOpen"
      title="Hapus dokumen?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ document?.title }}</strong> akan hilang dari
        daftar. Berkasnya tidak dihapus permanen dari server. Dokumen yang
        dipakai sebagai bukti transaksi tidak bisa dihapus.
      </p>
      <template #footer>
        <BaseButton @click="deleteOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="deleting" @click="confirmDelete"
          >Hapus</BaseButton
        >
      </template>
    </BaseModal>
  </BaseModal>
</template>
