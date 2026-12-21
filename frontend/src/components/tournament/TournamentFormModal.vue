<script setup>
import { computed, reactive, ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, required: true },
  tournament: { type: Object, default: null }, // kosong = buat baru, terisi = ubah
});
const emit = defineEmits(["saved", "deleted"]);

const GAME_SUGGESTIONS = [
  "Mobile Legends",
  "Valorant",
  "Free Fire",
  "PUBG Mobile",
  "EA FC",
  "Futsal",
];

const isEdit = computed(() => !!props.tournament);

const form = reactive({ name: "", game: "" });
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
    name: props.tournament?.name ?? "",
    game: props.tournament?.game ?? "",
  });
});

function validate() {
  const found = {};
  if (!form.name.trim()) found.name = "Nama turnamen wajib diisi.";
  if (!form.game.trim()) found.game = "Nama gim wajib diisi.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = { name: form.name.trim(), game: form.game.trim() };
  try {
    const saved = isEdit.value
      ? await tournamentsApi.update(props.tournament.tournament_id, payload)
      : await tournamentsApi.create(props.event.event_id, payload);
    emit(
      "saved",
      isEdit.value ? "Turnamen diperbarui." : "Turnamen dibuat.",
      saved,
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

async function confirmDelete() {
  deleting.value = true;
  try {
    await tournamentsApi.remove(props.tournament.tournament_id);
    deleteOpen.value = false;
    open.value = false;
    emit("deleted", "Turnamen dihapus.");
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
    :title="isEdit ? 'Ubah turnamen' : 'Buat turnamen'"
    :subtitle="event.name"
    width="max-w-[560px]"
  >
    <form
      id="tournament-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <BaseInput
        v-model="form.name"
        label="Nama turnamen"
        placeholder="Contoh: Turnamen Mobile Legends Antar Fakultas"
        required
        :error="errors.name"
      />
      <div>
        <BaseInput
          v-model="form.game"
          label="Gim"
          list="tournament-games"
          placeholder="Contoh: Mobile Legends"
          autocomplete="off"
          required
          :error="errors.game"
        />
        <datalist id="tournament-games">
          <option v-for="item in GAME_SUGGESTIONS" :key="item" :value="item" />
        </datalist>
      </div>

      <div
        class="rounded-xl bg-primary-tint px-5 py-4 text-[13px] leading-relaxed font-medium text-primary-dark"
      >
        Format turnamen adalah gugur. Setelah dibuat, daftarkan tim, lalu susun
        bagannya.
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
        Hapus turnamen
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="tournament-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Buat turnamen" }}
      </BaseButton>
    </template>

    <BaseModal
      v-model="deleteOpen"
      title="Hapus turnamen?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ tournament?.name }}</strong> akan dihapus
        permanen, termasuk semua tim, bagan, dan skornya. Tindakan ini tidak
        bisa dibatalkan.
      </p>
      <template #footer>
        <BaseButton @click="deleteOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="deleting" @click="confirmDelete"
          >Hapus turnamen</BaseButton
        >
      </template>
    </BaseModal>
  </BaseModal>
</template>
