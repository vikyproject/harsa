<script setup>
import { computed, reactive, ref, watch } from "vue";
import { eventsApi } from "@/api/events";
import { usersApi } from "@/api/users";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";

const open = defineModel({ type: Boolean });
const emit = defineEmits(["saved"]);

const form = reactive({
  name: "",
  description: "",
  location: "",
  start_date: "",
  end_date: "",
  ketua_id: "",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);
const users = ref([]);
const usersLoading = ref(false);
const usersError = ref("");

const ketuaOptions = computed(() => [
  {
    value: "",
    label: usersLoading.value ? "Memuat pengguna..." : "Pilih ketua event",
  },
  ...users.value.map((user) => ({
    value: user.user_id,
    label: `${user.name} (${user.email})`,
  })),
]);

async function loadUsers() {
  usersLoading.value = true;
  usersError.value = "";
  try {
    users.value = await usersApi.options();
  } catch (error) {
    usersError.value = apiError(error);
  } finally {
    usersLoading.value = false;
  }
}

watch(open, (isOpen) => {
  if (!isOpen) return;
  Object.assign(form, {
    name: "",
    description: "",
    location: "",
    start_date: "",
    end_date: "",
    ketua_id: "",
  });
  errors.value = {};
  message.value = "";
  loadUsers(); // dimuat ulang setiap dibuka agar akun yang baru dibuat ikut muncul
});

// Tanggal selesai mengikuti tanggal mulai bila belum diisi atau lebih awal
watch(
  () => form.start_date,
  (start) => {
    if (start && (!form.end_date || form.end_date < start))
      form.end_date = start;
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
  if (!form.ketua_id) found.ketua_id = "Ketua event wajib dipilih.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  try {
    const event = await eventsApi.create({
      name: form.name.trim(),
      description: form.description.trim() || null,
      location: form.location.trim() || null,
      start_date: form.start_date,
      end_date: form.end_date,
      ketua_id: Number(form.ketua_id),
    });
    emit("saved", event);
    open.value = false;
  } catch (error) {
    const perField = fieldErrors(error);
    if (Object.keys(perField).length) errors.value = perField;
    else message.value = apiError(error);
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    title="Buat event baru"
    subtitle="Event baru berstatus Draft sampai diubah ke Berjalan."
    width="max-w-[720px]"
  >
    <form id="event-form" class="space-y-5" novalidate @submit.prevent="submit">
      <BaseInput
        v-model="form.name"
        label="Nama event"
        placeholder="Contoh: Turnamen Mobile Legends Antar Fakultas"
        required
        :error="errors.name"
      />
      <BaseInput
        v-model="form.description"
        label="Deskripsi"
        multiline
        :rows="3"
        placeholder="Tuliskan tujuan, peserta, dan gambaran singkat event"
        :error="errors.description"
      />
      <BaseInput
        v-model="form.location"
        label="Lokasi"
        placeholder="Contoh: Aula Utama, Gedung Kemahasiswaan"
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

      <BaseSelect
        v-model="form.ketua_id"
        label="Ketua event"
        required
        :options="ketuaOptions"
        :disabled="usersLoading"
        :error="errors.ketua_id || usersError"
        hint="Ketua mengelola event ini dan menyusun panitia. Hanya Admin yang dapat menunjuk ketua."
      />

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </form>

    <template #footer>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="event-form"
        variant="primary"
        :loading="loading"
        >Simpan event</BaseButton
      >
    </template>
  </BaseModal>
</template>
