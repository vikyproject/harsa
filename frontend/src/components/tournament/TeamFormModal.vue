<script setup>
import { computed, reactive, ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const MAX_SEED = 64;

const open = defineModel({ type: Boolean });
const props = defineProps({
  tournament: { type: Object, required: true },
  team: { type: Object, default: null }, // kosong = tambah, terisi = ubah
});
const emit = defineEmits(["saved"]);

const isEdit = computed(() => !!props.team);
const preparing = computed(() => props.tournament.status === "persiapan");
// Nomor unggulan memengaruhi bagan, jadi terkunci setelah bagan disusun
const seedLocked = computed(() => isEdit.value && !preparing.value);

const form = reactive({ name: "", captain_name: "", seed: "" });
const errors = ref({});
const message = ref("");
const loading = ref(false);
const deleteOpen = ref(false);
const deleting = ref(false);

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  Object.assign(form, {
    name: props.team?.name ?? "",
    captain_name: props.team?.captain_name ?? "",
    seed: props.team?.seed ?? "",
  });
});

function seedValue() {
  return form.seed === "" || form.seed === null || form.seed === undefined
    ? null
    : Number(form.seed);
}

function validate() {
  const found = {};
  if (!form.name.trim()) found.name = "Nama tim wajib diisi.";
  const seed = seedValue();
  if (
    seed !== null &&
    (!Number.isInteger(seed) || seed < 1 || seed > MAX_SEED)
  ) {
    found.seed = `Nomor unggulan harus antara 1 dan ${MAX_SEED}.`;
  }
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = {
    name: form.name.trim(),
    captain_name: form.captain_name.trim() || null,
  };
  // Nomor unggulan hanya dikirim bila boleh diubah
  if (!seedLocked.value) payload.seed = seedValue();

  try {
    if (isEdit.value)
      await tournamentsApi.updateTeam(props.team.team_id, payload);
    else
      await tournamentsApi.createTeam(props.tournament.tournament_id, payload);
    emit("saved", isEdit.value ? "Tim diperbarui." : "Tim ditambahkan.");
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
    await tournamentsApi.removeTeam(props.team.team_id);
    deleteOpen.value = false;
    open.value = false;
    emit("saved", "Tim dihapus.");
  } catch (error) {
    deleteOpen.value = false;
    message.value = fieldErrors(error).team || apiError(error);
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="isEdit ? 'Ubah tim' : 'Tambah tim'"
    :subtitle="tournament.name"
    width="max-w-[520px]"
  >
    <form id="team-form" class="space-y-5" novalidate @submit.prevent="submit">
      <BaseInput
        v-model="form.name"
        label="Nama tim"
        placeholder="Contoh: Garuda Esports"
        required
        :error="errors.name"
      />
      <BaseInput
        v-model="form.captain_name"
        label="Nama kapten"
        placeholder="Opsional"
        autocomplete="off"
        :error="errors.captain_name"
      />
      <BaseInput
        v-model="form.seed"
        label="Nomor unggulan"
        type="number"
        min="1"
        :max="MAX_SEED"
        placeholder="Kosongkan bila tidak berunggulan"
        :disabled="seedLocked"
        :error="errors.seed"
        :hint="
          seedLocked
            ? 'Nomor unggulan tidak bisa diubah setelah bagan disusun.'
            : '1 = unggulan teratas. Unggulan teratas mendapat bye bila jumlah tim ganjil, dan baru bertemu di final.'
        "
      />

      <p
        v-if="!isEdit && !preparing"
        class="rounded-[10px] bg-warn-tint px-4 py-3 text-sm text-warn"
      >
        Tim baru hanya bisa ditambahkan sebelum bagan disusun.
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
        v-if="isEdit && preparing"
        type="button"
        class="mr-auto self-center text-sm font-bold text-danger hover:underline"
        @click="deleteOpen = true"
      >
        Hapus tim
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="team-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Tambahkan tim" }}
      </BaseButton>
    </template>

    <BaseModal v-model="deleteOpen" title="Hapus tim?" width="max-w-[480px]">
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ team?.name }}</strong> akan dihapus dari
        turnamen ini.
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
