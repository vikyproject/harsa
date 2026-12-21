<script setup>
import { computed, reactive, ref, watch } from "vue";
import { sponsorsApi } from "@/api/sponsors";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  sponsor: { type: Object, default: null }, // kosong = tambah, terisi = ubah
});
const emit = defineEmits(["saved"]);

const isEdit = computed(() => !!props.sponsor);

const form = reactive({
  name: "",
  contact_person: "",
  email: "",
  phone: "",
  notes: "",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  Object.assign(form, {
    name: props.sponsor?.name ?? "",
    contact_person: props.sponsor?.contact_person ?? "",
    email: props.sponsor?.email ?? "",
    phone: props.sponsor?.phone ?? "",
    notes: props.sponsor?.notes ?? "",
  });
});

function validate() {
  const found = {};
  if (!form.name.trim()) found.name = "Nama sponsor wajib diisi.";
  if (form.email.trim() && !/^\S+@\S+\.\S+$/.test(form.email.trim()))
    found.email = "Format email tidak valid.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = {
    name: form.name.trim(),
    contact_person: form.contact_person.trim() || null,
    email: form.email.trim() || null,
    phone: form.phone.trim() || null,
    notes: form.notes.trim() || null,
  };
  try {
    const sponsor = isEdit.value
      ? await sponsorsApi.update(props.sponsor.sponsor_id, payload)
      : await sponsorsApi.create(payload);
    emit(
      "saved",
      sponsor,
      isEdit.value ? "Data sponsor diperbarui." : "Sponsor ditambahkan.",
    );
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
    :title="isEdit ? 'Ubah sponsor' : 'Tambah sponsor'"
    :subtitle="
      isEdit ? sponsor?.name : 'Data sponsor dipakai ulang di semua event.'
    "
  >
    <form
      id="sponsor-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <BaseInput
        v-model="form.name"
        label="Nama sponsor"
        placeholder="Contoh: PT Nusantara Digital"
        required
        :error="errors.name"
      />
      <BaseInput
        v-model="form.contact_person"
        label="Nama kontak"
        placeholder="Nama orang yang dihubungi di pihak sponsor"
        :error="errors.contact_person"
      />
      <div class="grid gap-5 sm:grid-cols-2">
        <BaseInput
          v-model="form.email"
          label="Email"
          type="email"
          placeholder="nama@perusahaan.com"
          autocomplete="off"
          :error="errors.email"
        />
        <BaseInput
          v-model="form.phone"
          label="Telepon"
          type="tel"
          placeholder="0812 0000 0000"
          maxlength="13"
          autocomplete="off"
          :error="errors.phone"
        />
      </div>
      <BaseInput
        v-model="form.notes"
        label="Catatan"
        multiline
        :rows="3"
        placeholder="Contoh: lebih suka dihubungi lewat email"
        :error="errors.notes"
      />

      <div
        v-if="!isEdit"
        class="rounded-xl bg-primary-tint px-5 py-4 text-[13px] leading-relaxed font-medium text-primary-dark"
      >
        Sponsor tampil di halaman Sponsor setelah punya kesepakatan berstatus
        Deal di salah satu event.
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
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="sponsor-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Simpan sponsor" }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
