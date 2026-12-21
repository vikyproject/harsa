<script setup>
import { ref, watch } from "vue";
import { usersApi } from "@/api/users";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({ user: { type: Object, default: null } });
const emit = defineEmits(["saved"]);

const password = ref("");
const error = ref("");
const loading = ref(false);
const show = ref(false);

watch(open, (isOpen) => {
  if (isOpen) {
    password.value = "";
    error.value = "";
    show.value = false;
  }
});

async function submit() {
  error.value = "";
  if (password.value.length < 8) {
    error.value = "Kata sandi minimal 8 karakter.";
    return;
  }

  loading.value = true;
  try {
    await usersApi.update(props.user.user_id, { password: password.value });
    emit("saved", `Kata sandi ${props.user.name} berhasil diatur ulang.`);
    open.value = false;
  } catch (e) {
    error.value = fieldErrors(e).password || apiError(e);
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    title="Atur ulang kata sandi"
    :subtitle="user?.name"
    width="max-w-[480px]"
  >
    <form id="reset-form" class="space-y-4" novalidate @submit.prevent="submit">
      <BaseInput
        v-model="password"
        label="Kata sandi baru"
        :type="show ? 'text' : 'password'"
        placeholder="Minimal 8 karakter"
        autocomplete="new-password"
        required
        :error="error"
      >
        <template #suffix>
          <button
            type="button"
            class="rounded-lg px-2 py-1 text-xs font-bold text-primary hover:bg-primary-tint"
            @click="show = !show"
          >
            {{ show ? "Sembunyikan" : "Tampilkan" }}
          </button>
        </template>
      </BaseInput>
      <p
        class="rounded-[10px] bg-primary-tint px-4 py-3 text-[13px] text-primary-dark"
      >
        Setelah diatur ulang, pengguna ini keluar dari semua perangkat dan harus
        masuk lagi dengan kata sandi baru.
      </p>
    </form>

    <template #footer>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="reset-form"
        variant="primary"
        :loading="loading"
      >
        Atur ulang
      </BaseButton>
    </template>
  </BaseModal>
</template>
