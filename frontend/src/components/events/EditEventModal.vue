<script setup>
import { reactive, ref, watch } from "vue";
import { eventsApi } from "@/api/events";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, default: null },
  canDelete: Boolean,
});
const emit = defineEmits(["saved", "deleted"]);

const form = reactive({
  name: "",
  description: "",
  location: "",
  start_date: "",
  end_date: "",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);
const deleteOpen = ref(false);
const deleting = ref(false);

watch(open, (isOpen) => {
  if (!isOpen || !props.event) return;
  Object.assign(form, {
    name: props.event.name,
    description: props.event.description ?? "",
    location: props.event.location ?? "",
    start_date: props.event.start_date,
    end_date: props.event.end_date,
  });
  errors.value = {};
  message.value = "";
});

// Tanggal selesai ikut maju bila tanggal mulai digeser melewatinya
watch(
  () => form.start_date,
  (start) => {
    if (start && form.end_date && form.end_date < start) form.end_date = start;
  },
);

function validate() {
  const found = {};
  if (!form.name.trim()) found.name = "Nama event wajib diisi.";
  if (!form.start_date) found.start_date = "Tanggal mulai wajib diisi.";
  if (!form.end_date) found.end_date = "Tanggal selesai wajib diisi.";
  else if (form.start_date && form.end_date < form.start_date) {
    found.end_date = "Tanggal selesai tidak boleh sebelum tanggal mulai.";
  }
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  try {
    const updated = await eventsApi.update(props.event.event_id, {
      name: form.name.trim(),
      description: form.description.trim() || null,
      location: form.location.trim() || null,
      start_date: form.start_date,
      end_date: form.end_date,
    });
    emit("saved", updated);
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
    await eventsApi.remove(props.event.event_id);
    deleteOpen.value = false;
    open.value = false;
    emit("deleted");
  } catch (error) {
    deleteOpen.value = false;
    message.value = apiError(error);
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    title="Ubah event"
    :subtitle="event?.name"
    width="max-w-[720px]"
  >
    <form
      id="edit-event-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <BaseInput
        v-model="form.name"
        label="Nama event"
        required
        :error="errors.name"
      />
      <BaseInput
        v-model="form.description"
        label="Deskripsi"
        multiline
        :rows="3"
        :error="errors.description"
      />
      <BaseInput
        v-model="form.location"
        label="Lokasi"
        :error="errors.location"
      />

      <div class="grid gap-5 sm:grid-cols-2">
        <BaseInput
          v-model="form.start_date"
          label="Tanggal mulai"
          type="date"
          required
          :error="errors.start_date"
        />
        <BaseInput
          v-model="form.end_date"
          label="Tanggal selesai"
          type="date"
          required
          :min="form.start_date || undefined"
          :error="errors.end_date"
        />
      </div>

      <p class="text-xs text-muted">
        Status diubah lewat label status di header event. Ketua diganti oleh
        Admin lewat tab Panitia.
      </p>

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
        v-if="canDelete"
        type="button"
        class="mr-auto self-center text-sm font-bold text-danger hover:underline"
        @click="deleteOpen = true"
      >
        Hapus event
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="edit-event-form"
        variant="primary"
        :loading="loading"
      >
        Simpan perubahan
      </BaseButton>
    </template>

    <BaseModal v-model="deleteOpen" title="Hapus event?" width="max-w-[480px]">
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ event?.name }}</strong> akan hilang dari
        daftar dan tidak bisa dibuka lagi oleh siapa pun. Data tidak dihapus
        permanen dari database.
      </p>
      <template #footer>
        <BaseButton @click="deleteOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="deleting" @click="confirmDelete"
          >Hapus event</BaseButton
        >
      </template>
    </BaseModal>
  </BaseModal>
</template>
