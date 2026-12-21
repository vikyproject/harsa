<script setup>
import { computed, ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  tournament: { type: Object, required: true },
  regenerate: Boolean, // true = menyusun ulang bagan yang sudah ada
});
const emit = defineEmits(["done"]);

const MIN_TEAMS = 2;
const MAX_TEAMS = 64;

const OPTIONS = [
  {
    value: "unggulan",
    title: "Menurut unggulan",
    desc: "Tim berunggulan ditempatkan menurut nomornya. Tim tanpa unggulan diacak dan mengisi sisanya.",
  },
  {
    value: "acak",
    title: "Acak penuh",
    desc: "Semua tim diacak, nomor unggulan diabaikan untuk penempatan.",
  },
];

const mode = ref("unggulan");
const loading = ref(false);
const message = ref("");

const teams = computed(() => props.tournament.teams_count ?? 0);
const valid = computed(
  () => teams.value >= MIN_TEAMS && teams.value <= MAX_TEAMS,
);

const size = computed(() => {
  let value = 2;
  while (value < teams.value) value *= 2;
  return value;
});
const byes = computed(() => size.value - teams.value);
const rounds = computed(() => Math.round(Math.log2(size.value)));

watch(open, (isOpen) => {
  if (!isOpen) return;
  mode.value = "unggulan";
  message.value = "";
});

async function submit() {
  message.value = "";
  loading.value = true;
  try {
    await tournamentsApi.generate(props.tournament.tournament_id, mode.value);
    emit("done", props.regenerate ? "Bagan disusun ulang." : "Bagan disusun.");
    open.value = false;
  } catch (error) {
    const perField = fieldErrors(error);
    message.value =
      perField.teams || perField.bracket || perField.mode || apiError(error);
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="regenerate ? 'Susun ulang bagan' : 'Susun bagan'"
    :subtitle="tournament.name"
    width="max-w-[560px]"
  >
    <div class="space-y-5">
      <div
        v-if="valid"
        class="rounded-xl bg-canvas px-5 py-4 text-sm leading-relaxed"
      >
        <p>
          <strong>{{ teams }} tim</strong> menjadi bagan
          <strong>{{ size }} slot</strong> dengan
          <strong>{{ rounds }} ronde</strong>.
        </p>
        <p v-if="byes > 0" class="mt-1 text-muted">
          {{ byes }} tim berunggulan teratas mendapat
          <strong class="text-ink">bye</strong> (lolos otomatis di ronde
          pertama).
        </p>
        <p v-else class="mt-1 text-muted">Jumlah tim pas, tidak ada bye.</p>
      </div>
      <p v-else class="rounded-[10px] bg-warn-tint px-4 py-3 text-sm text-warn">
        Bagan membutuhkan {{ MIN_TEAMS }} sampai {{ MAX_TEAMS }} tim. Saat ini
        ada {{ teams }} tim.
      </p>

      <div>
        <p class="mb-1.5 text-[13px] font-bold">Cara penempatan</p>
        <div class="grid gap-3" role="radiogroup">
          <button
            v-for="option in OPTIONS"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="mode === option.value"
            class="rounded-xl border-2 p-4 text-left transition"
            :class="
              mode === option.value
                ? 'border-primary bg-primary-tint'
                : 'border-field bg-surface hover:bg-canvas'
            "
            @click="mode = option.value"
          >
            <span class="flex items-center gap-2 text-sm font-bold">
              <span
                class="flex size-4 shrink-0 items-center justify-center rounded-full border-2"
                :class="
                  mode === option.value ? 'border-primary' : 'border-field'
                "
              >
                <span
                  v-if="mode === option.value"
                  class="size-2 rounded-full bg-primary"
                />
              </span>
              {{ option.title }}
            </span>
            <span class="mt-2 block text-xs leading-relaxed text-muted">{{
              option.desc
            }}</span>
          </button>
        </div>
      </div>

      <p class="text-xs leading-relaxed text-muted">
        Setelah bagan disusun, tim baru tidak bisa ditambahkan dan nomor
        unggulan terkunci.
        <template v-if="regenerate"
          >Bagan lama akan diganti. Bagan hanya bisa disusun ulang selama belum
          ada pertandingan yang dimainkan.</template
        >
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
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        variant="primary"
        :loading="loading"
        :disabled="!valid"
        @click="submit"
      >
        {{ regenerate ? "Susun ulang" : "Susun bagan" }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
