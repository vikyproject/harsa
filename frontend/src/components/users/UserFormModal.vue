<script setup>
import { computed, reactive, ref, watch } from "vue";
import { usersApi } from "@/api/users";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseToggle from "@/components/ui/BaseToggle.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  user: { type: Object, default: null },
  selfId: Number,
});
const emit = defineEmits(["saved"]);

const isEdit = computed(() => !!props.user);
const isSelf = computed(
  () => isEdit.value && props.user.user_id === props.selfId,
);

const form = reactive({
  name: "",
  email: "",
  password: "",
  role: "anggota",
  is_active: true,
});
const errors = ref({});
const message = ref("");
const loading = ref(false);
const showPassword = ref(false);

const roles = [
  {
    value: "anggota",
    title: "Anggota",
    desc: "Jabatan ditentukan per event di tab Panitia.",
  },
  { value: "admin", title: "Admin", desc: "Akses penuh ke data organisasi." },
];

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  showPassword.value = false;
  if (props.user) {
    Object.assign(form, {
      name: props.user.name,
      email: props.user.email,
      password: "",
      role: props.user.role,
      is_active: props.user.is_active,
    });
  } else {
    Object.assign(form, {
      name: "",
      email: "",
      password: "",
      role: "anggota",
      is_active: true,
    });
  }
});

function validate() {
  const found = {};
  if (!form.name.trim()) found.name = "Nama wajib diisi.";
  if (!form.email.trim()) found.email = "Email wajib diisi.";
  else if (!/^\S+@\S+\.\S+$/.test(form.email.trim()))
    found.email = "Format email tidak valid.";
  if (!isEdit.value) {
    if (!form.password) found.password = "Kata sandi awal wajib diisi.";
    else if (form.password.length < 8)
      found.password = "Kata sandi minimal 8 karakter.";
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
      await usersApi.update(props.user.user_id, {
        name: form.name.trim(),
        email: form.email.trim(),
        role: form.role,
      });
    } else {
      await usersApi.create({
        name: form.name.trim(),
        email: form.email.trim(),
        password: form.password,
        role: form.role,
        is_active: form.is_active,
      });
    }
    emit(
      "saved",
      isEdit.value ? "Akun berhasil diperbarui." : "Akun berhasil dibuat.",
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
    :title="isEdit ? 'Ubah akun' : 'Tambah akun'"
    :subtitle="
      isEdit
        ? user?.email
        : 'Akun dibuat oleh Admin; pengguna tidak mendaftar sendiri.'
    "
  >
    <form id="user-form" class="space-y-5" novalidate @submit.prevent="submit">
      <BaseInput
        v-model="form.name"
        label="Nama lengkap"
        placeholder="Contoh: Rani Alifia"
        required
        :error="errors.name"
      />
      <BaseInput
        v-model="form.email"
        label="Email"
        type="email"
        placeholder="nama@kampus.ac.id"
        autocomplete="off"
        required
        :error="errors.email"
      />
      <BaseInput
        v-if="!isEdit"
        v-model="form.password"
        label="Kata sandi awal"
        :type="showPassword ? 'text' : 'password'"
        placeholder="Minimal 8 karakter"
        autocomplete="new-password"
        required
        :error="errors.password"
        hint="Pengguna dapat menggantinya sendiri setelah masuk."
      >
        <template #suffix>
          <button
            type="button"
            class="rounded-lg px-2 py-1 text-xs font-bold text-primary hover:bg-primary-tint"
            @click="showPassword = !showPassword"
          >
            {{ showPassword ? "Sembunyikan" : "Tampilkan" }}
          </button>
        </template>
      </BaseInput>

      <div>
        <p class="mb-1.5 text-[13px] font-bold">
          Peran akun <span class="text-danger">*</span>
        </p>
        <div class="grid grid-cols-2 gap-3" role="radiogroup">
          <button
            v-for="role in roles"
            :key="role.value"
            type="button"
            role="radio"
            :aria-checked="form.role === role.value"
            :disabled="isSelf"
            class="rounded-xl border-2 p-4 text-left transition disabled:cursor-not-allowed disabled:opacity-60"
            :class="
              form.role === role.value
                ? 'border-primary bg-primary-tint'
                : 'border-field bg-surface hover:bg-canvas'
            "
            @click="form.role = role.value"
          >
            <span class="flex items-center gap-2 text-sm font-bold">
              <span
                class="flex size-4 items-center justify-center rounded-full border-2"
                :class="
                  form.role === role.value ? 'border-primary' : 'border-field'
                "
              >
                <span
                  v-if="form.role === role.value"
                  class="size-2 rounded-full bg-primary"
                />
              </span>
              {{ role.title }}
            </span>
            <span class="mt-2 block text-xs leading-relaxed text-muted">{{
              role.desc
            }}</span>
          </button>
        </div>
        <p v-if="errors.role" class="mt-1.5 text-xs text-danger">
          {{ errors.role }}
        </p>
        <p v-else-if="isSelf" class="mt-1.5 text-xs text-muted">
          Kamu tidak dapat mengubah peran akunmu sendiri.
        </p>
      </div>

      <div
        v-if="!isEdit"
        class="flex items-center gap-4 rounded-xl border border-line bg-canvas p-4"
      >
        <BaseToggle v-model="form.is_active" />
        <div>
          <p class="text-sm font-bold">Akun aktif</p>
          <p class="text-xs text-muted">
            Akun nonaktif tidak dapat masuk ke aplikasi.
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
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="user-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Buat akun" }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
