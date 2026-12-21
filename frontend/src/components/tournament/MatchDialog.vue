<script setup>
import { computed, ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { apiError } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  match: { type: Object, default: null },
  roundName: { type: String, default: "" },
  tournamentName: { type: String, default: "" },
});
const emit = defineEmits(["changed"]);

const scoreA = ref("");
const scoreB = ref("");
const schedule = ref("");
const message = ref("");
const acting = ref("");

const ready = computed(() => !!props.match?.is_ready);
const status = computed(() => props.match?.status ?? "menunggu");
const finished = computed(() => status.value === "selesai");

const statusPill = computed(
  () =>
    ({
      menunggu: { label: "Menunggu", tone: "soft" },
      berlangsung: { label: "LIVE", tone: "gold" },
      selesai: { label: "Selesai", tone: "primary" },
    })[status.value],
);

function toScore(value) {
  if (value === "" || value === null || value === undefined) return null;
  const number = Number(value);
  return Number.isInteger(number) ? number : null;
}

const previewWinner = computed(() => {
  const a = toScore(scoreA.value);
  const b = toScore(scoreB.value);
  if (a === null || b === null || a === b || a < 0 || b < 0) return null;
  return a > b ? props.match?.team_a?.name : props.match?.team_b?.name;
});

watch(open, (isOpen) => {
  if (!isOpen || !props.match) return;
  message.value = "";
  acting.value = "";
  scoreA.value = props.match.score_a ?? "";
  scoreB.value = props.match.score_b ?? "";
  schedule.value = props.match.scheduled_at ?? "";
});

// Menjalankan satu aksi; dialog ditutup bila $close bernilai true
async function run(key, action, successMessage, close = false) {
  message.value = "";
  acting.value = key;
  try {
    await action();
    emit("changed", successMessage);
    if (close) open.value = false;
  } catch (error) {
    message.value = apiError(error);
  } finally {
    acting.value = "";
  }
}

function start() {
  return run(
    "start",
    () => tournamentsApi.setMatchStatus(props.match.match_id, "berlangsung"),
    "Pertandingan dimulai (LIVE).",
  );
}

function backToWaiting() {
  return run(
    "back",
    () => tournamentsApi.setMatchStatus(props.match.match_id, "menunggu"),
    "Pertandingan dikembalikan ke Menunggu.",
  );
}

function saveResult() {
  message.value = "";
  const a = toScore(scoreA.value);
  const b = toScore(scoreB.value);
  if (a === null || b === null) {
    message.value = "Isi skor kedua tim dengan angka bulat.";
    return;
  }
  if (a < 0 || b < 0) {
    message.value = "Skor tidak boleh negatif.";
    return;
  }
  if (a === b) {
    message.value =
      "Skor tidak boleh seri. Turnamen gugur membutuhkan satu pemenang.";
    return;
  }
  return run(
    "result",
    () => tournamentsApi.setResult(props.match.match_id, a, b),
    finished.value
      ? "Hasil dikoreksi."
      : "Hasil disimpan. Pemenang maju ke ronde berikutnya.",
    true,
  );
}

function saveSchedule(clear = false) {
  if (clear) schedule.value = "";
  return run(
    "schedule",
    () =>
      tournamentsApi.setSchedule(props.match.match_id, schedule.value || null),
    schedule.value ? "Jadwal disimpan." : "Jadwal dikosongkan.",
    true,
  );
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="
      match
        ? `${roundName} \u00b7 Pertandingan ${match.position}`
        : 'Pertandingan'
    "
    :subtitle="tournamentName"
    width="max-w-[560px]"
  >
    <div v-if="match" class="space-y-6">
      <div class="flex items-center justify-between gap-3">
        <BasePill :tone="statusPill.tone">{{ statusPill.label }}</BasePill>
        <p v-if="!ready" class="text-xs text-muted">
          Menunggu pemenang ronde sebelumnya
        </p>
      </div>

      <!-- Skor: hanya bila kedua tim sudah ada -->
      <section v-if="ready">
        <h3 class="mb-3 text-sm font-extrabold">
          {{ finished ? "Koreksi hasil" : "Hasil pertandingan" }}
        </h3>
        <div class="space-y-2.5">
          <div
            class="flex items-center gap-3 rounded-xl border border-line px-4 py-3"
          >
            <span class="w-6 text-center text-xs text-faint">{{
              match.team_a.seed ?? ""
            }}</span>
            <span class="min-w-0 flex-1 truncate text-sm font-bold">{{
              match.team_a.name
            }}</span>
            <input
              v-model="scoreA"
              type="number"
              min="0"
              max="999"
              inputmode="numeric"
              class="h-10 w-20 rounded-[10px] border border-field bg-surface px-3 text-center text-base font-extrabold focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
              :aria-label="`Skor ${match.team_a.name}`"
            />
          </div>
          <div
            class="flex items-center gap-3 rounded-xl border border-line px-4 py-3"
          >
            <span class="w-6 text-center text-xs text-faint">{{
              match.team_b.seed ?? ""
            }}</span>
            <span class="min-w-0 flex-1 truncate text-sm font-bold">{{
              match.team_b.name
            }}</span>
            <input
              v-model="scoreB"
              type="number"
              min="0"
              max="999"
              inputmode="numeric"
              class="h-10 w-20 rounded-[10px] border border-field bg-surface px-3 text-center text-base font-extrabold focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
              :aria-label="`Skor ${match.team_b.name}`"
            />
          </div>
        </div>
        <p
          class="mt-2.5 min-h-5 text-[13px]"
          :class="previewWinner ? 'font-bold text-primary-dark' : 'text-muted'"
        >
          {{
            previewWinner
              ? `Pemenang: ${previewWinner}`
              : "Pemenang ditentukan dari skor tertinggi. Skor tidak boleh seri."
          }}
        </p>
        <p v-if="finished" class="mt-1 text-xs leading-relaxed text-muted">
          Skor boleh dikoreksi kapan saja. Pemenang hanya bisa diganti selama
          pertandingan berikutnya belum dimulai.
        </p>
      </section>

      <!-- Status Live -->
      <section
        v-if="ready && !finished"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-canvas px-5 py-4"
      >
        <p class="text-sm text-muted">
          {{
            status === "berlangsung"
              ? "Pertandingan sedang berlangsung dan tampil dengan label LIVE."
              : "Tandai sebagai LIVE saat pertandingan dimulai."
          }}
        </p>
        <BaseButton
          v-if="status === 'menunggu'"
          size="sm"
          :loading="acting === 'start'"
          @click="start"
        >
          Mulai (LIVE)
        </BaseButton>
        <BaseButton
          v-else
          size="sm"
          :loading="acting === 'back'"
          @click="backToWaiting"
          >Kembalikan ke Menunggu</BaseButton
        >
      </section>

      <!-- Jadwal -->
      <section>
        <h3 class="mb-3 text-sm font-extrabold">Jadwal</h3>
        <div class="flex flex-wrap items-center gap-3">
          <input
            v-model="schedule"
            type="datetime-local"
            class="h-10 rounded-[10px] border border-field bg-surface px-3 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
            aria-label="Jadwal pertandingan"
          />
          <BaseButton
            size="sm"
            :loading="acting === 'schedule'"
            @click="saveSchedule(false)"
            >Simpan jadwal</BaseButton
          >
          <button
            v-if="match.scheduled_at"
            type="button"
            class="text-xs font-bold text-primary hover:underline"
            @click="saveSchedule(true)"
          >
            Kosongkan
          </button>
        </div>
      </section>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </div>

    <template #footer>
      <BaseButton @click="open = false">Tutup</BaseButton>
      <BaseButton
        v-if="match && ready"
        variant="primary"
        :loading="acting === 'result'"
        @click="saveResult"
      >
        {{ finished ? "Simpan koreksi" : "Simpan hasil" }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
