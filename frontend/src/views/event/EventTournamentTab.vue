<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { tournamentsApi } from "@/api/tournaments";
import { useEventContext } from "@/composables/useEventContext";
import { useToastStore } from "@/stores/toast";
import { downloadFile } from "@/utils/download";
import { apiError } from "@/utils/errors";
import { TOURNAMENT_STATUS } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BracketView from "@/components/tournament/BracketView.vue";
import GenerateBracketModal from "@/components/tournament/GenerateBracketModal.vue";
import ImportTeamsModal from "@/components/tournament/ImportTeamsModal.vue";
import MatchDialog from "@/components/tournament/MatchDialog.vue";
import TeamFormModal from "@/components/tournament/TeamFormModal.vue";
import TeamList from "@/components/tournament/TeamList.vue";
import TournamentFormModal from "@/components/tournament/TournamentFormModal.vue";

const { event } = useEventContext();
const toast = useToastStore();

const tournaments = ref([]);
const canManage = ref(false); // Admin, ketua, koordinator, atau sekretaris event ini
const selectedId = ref(null);
const listLoading = ref(true);
const listError = ref("");

const tournament = ref(null); // detail beserta tim
const bracket = ref(null);
const detailLoading = ref(false);
const detailError = ref("");

// Dialog
const tournamentFormOpen = ref(false);
const editingTournament = ref(null);
const teamFormOpen = ref(false);
const editingTeam = ref(null);
const importOpen = ref(false);
const templateDownloading = ref(false);
const generateOpen = ref(false);
const regenerate = ref(false);
const resetOpen = ref(false);
const resetting = ref(false);
const matchOpen = ref(false);
const matchId = ref(null);

const DOT = {
  persiapan: "bg-faint",
  berjalan: "bg-gold",
  selesai: "bg-primary",
};

const liveCount = computed(() =>
  (bracket.value?.rounds ?? []).reduce(
    (total, round) =>
      total +
      round.matches.filter((match) => match.status === "berlangsung").length,
    0,
  ),
);

// Pertandingan yang sedang dibuka di dialog, dicari ulang dari bagan setiap kali data dimuat
const activeRound = computed(() =>
  (bracket.value?.rounds ?? []).find((round) =>
    round.matches.some((match) => match.match_id === matchId.value),
  ),
);
const activeMatch = computed(
  () =>
    activeRound.value?.matches.find(
      (match) => match.match_id === matchId.value,
    ) ?? null,
);

let listRequestId = 0;
let detailRequestId = 0;

async function loadList() {
  const current = ++listRequestId;
  listLoading.value = true;
  listError.value = "";
  try {
    const result = await tournamentsApi.listByEvent(event.value.event_id);
    if (current !== listRequestId) return;
    tournaments.value = result.data;
    canManage.value = result.abilities?.manage ?? false;

    // Pertahankan pilihan bila masih ada; kalau tidak, pilih yang pertama
    const stillThere = result.data.some(
      (item) => item.tournament_id === selectedId.value,
    );
    if (!stillThere) selectedId.value = result.data[0]?.tournament_id ?? null;
  } catch (error) {
    if (current === listRequestId) listError.value = apiError(error);
  } finally {
    if (current === listRequestId) listLoading.value = false;
  }
}

// silent = true: data diperbarui tanpa mengosongkan tampilan (setelah suatu aksi)
async function loadDetail({ silent = false } = {}) {
  const current = ++detailRequestId;
  detailError.value = "";
  if (!selectedId.value) {
    tournament.value = null;
    bracket.value = null;
    return;
  }
  if (!silent) {
    tournament.value = null;
    bracket.value = null;
    detailLoading.value = true;
  }
  try {
    const [detail, grid] = await Promise.all([
      tournamentsApi.get(selectedId.value),
      tournamentsApi.bracket(selectedId.value),
    ]);
    if (current !== detailRequestId) return;
    tournament.value = detail;
    bracket.value = grid;
  } catch (error) {
    if (current === detailRequestId) detailError.value = apiError(error);
  } finally {
    if (current === detailRequestId) detailLoading.value = false;
  }
}

watch(selectedId, () => loadDetail());

function refresh() {
  return Promise.all([loadList(), loadDetail({ silent: true })]);
}

// ---- turnamen
function openCreateTournament() {
  editingTournament.value = null;
  tournamentFormOpen.value = true;
}

function openEditTournament() {
  editingTournament.value = tournament.value;
  tournamentFormOpen.value = true;
}

async function onTournamentSaved(message, saved) {
  toast.success(message);
  if (!editingTournament.value && saved) {
    selectedId.value = saved.tournament_id; // memuat detailnya lewat watch
    await loadList();
  } else {
    await refresh();
  }
}

async function onTournamentDeleted(message) {
  toast.success(message);
  selectedId.value = null;
  await loadList();
}

// ---- tim
function openAddTeam() {
  editingTeam.value = null;
  teamFormOpen.value = true;
}

function openEditTeam(team) {
  editingTeam.value = team;
  teamFormOpen.value = true;
}

async function downloadTemplate() {
  templateDownloading.value = true;
  try {
    await downloadFile(
      tournamentsApi.teamsTemplateUrl(tournament.value.tournament_id),
      "template-import-tim.xlsx",
    );
  } catch (error) {
    toast.error(error.message);
  } finally {
    templateDownloading.value = false;
  }
}

function onSaved(message) {
  toast.success(message);
  refresh();
}

// ---- bagan
function openGenerate(again) {
  regenerate.value = again;
  generateOpen.value = true;
}

async function confirmReset() {
  resetting.value = true;
  try {
    await tournamentsApi.reset(
      tournament.value.tournament_id,
      bracket.value.has_played,
    );
    resetOpen.value = false;
    toast.success("Bagan direset.");
    await refresh();
  } catch (error) {
    resetOpen.value = false;
    toast.error(apiError(error));
  } finally {
    resetting.value = false;
  }
}

// ---- pertandingan
function openMatch(match) {
  matchId.value = match.match_id;
  matchOpen.value = true;
}

onMounted(loadList);
watch(
  () => event.value?.event_id,
  () => {
    selectedId.value = null;
    loadList();
  },
);
</script>

<template>
  <div class="space-y-6">
    <p v-if="listError" class="text-center text-sm text-danger">
      {{ listError }}
      <button type="button" class="ml-1 font-bold underline" @click="loadList">
        Coba lagi
      </button>
    </p>

    <p
      v-else-if="listLoading && !tournaments.length"
      class="py-16 text-center text-sm text-muted"
    >
      Memuat...
    </p>

    <div
      v-else-if="!tournaments.length"
      class="rounded-2xl border border-dashed border-field px-6 py-16 text-center"
    >
      <p class="text-base font-extrabold">Belum ada turnamen</p>
      <p class="mx-auto mt-2 max-w-md text-sm text-muted">
        {{
          canManage
            ? "Buat turnamen gim format gugur, daftarkan tim, lalu susun bagannya."
            : "Turnamen gim format gugur untuk event ini akan tampil di sini, lengkap dengan bagan dan skornya."
        }}
      </p>
      <BaseButton
        v-if="canManage"
        class="mt-6"
        variant="primary"
        @click="openCreateTournament"
        >Buat turnamen</BaseButton
      >
    </div>

    <template v-else>
      <!-- Pemilih turnamen -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-3">
          <button
            v-for="item in tournaments"
            :key="item.tournament_id"
            type="button"
            class="flex h-10 items-center gap-2.5 rounded-full px-5 text-sm transition"
            :class="
              selectedId === item.tournament_id
                ? 'bg-primary-tint font-bold text-primary-dark'
                : 'border border-line bg-surface font-medium text-muted hover:bg-canvas'
            "
            @click="selectedId = item.tournament_id"
          >
            <span class="size-2.5 rounded-full" :class="DOT[item.status]" />
            {{ item.name }}
          </button>
        </div>
        <BaseButton
          v-if="canManage"
          variant="primary"
          size="sm"
          @click="openCreateTournament"
          >Buat turnamen</BaseButton
        >
      </div>

      <p v-if="detailError" class="text-center text-sm text-danger">
        {{ detailError }}
        <button
          type="button"
          class="ml-1 font-bold underline"
          @click="loadDetail()"
        >
          Coba lagi
        </button>
      </p>
      <p
        v-else-if="detailLoading || !tournament || !bracket"
        class="py-16 text-center text-sm text-muted"
      >
        Memuat...
      </p>

      <template v-else>
        <!-- Ringkasan turnamen -->
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 class="text-xl font-extrabold">{{ tournament.name }}</h2>
            <p class="mt-1 text-sm text-muted">
              {{ tournament.game }} &nbsp;|&nbsp; Gugur &nbsp;|&nbsp;
              {{ tournament.teams_count }} tim
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <span
              v-if="liveCount"
              class="rounded-full bg-gold-tint px-3.5 py-1.5 text-xs font-extrabold text-gold-ink"
            >
              {{ liveCount }} pertandingan LIVE
            </span>
            <BasePill :tone="TOURNAMENT_STATUS[tournament.status].tone">
              {{ TOURNAMENT_STATUS[tournament.status].label }}
            </BasePill>
            <BaseButton v-if="canManage" size="sm" @click="openEditTournament"
              >Ubah turnamen</BaseButton
            >
          </div>
        </div>

        <!-- Juara -->
        <div
          v-if="bracket.champion"
          class="flex items-center gap-4 rounded-2xl border border-gold/40 bg-gold-tint px-6 py-5"
        >
          <span
            class="flex size-12 shrink-0 items-center justify-center rounded-full bg-gold text-sidebar"
          >
            <svg
              width="24"
              height="24"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0z" />
              <path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3" />
            </svg>
          </span>
          <div class="leading-tight">
            <p class="text-xs font-bold tracking-wide text-gold-ink uppercase">
              Juara
            </p>
            <p class="mt-1 text-xl font-extrabold">
              {{ bracket.champion.name }}
            </p>
          </div>
        </div>

        <!-- Bagan -->
        <BaseCard v-if="bracket.bracket_generated">
          <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-base font-extrabold">Bagan</h3>
            <div v-if="canManage" class="flex gap-2">
              <BaseButton
                v-if="!bracket.has_played && tournament.teams_count >= 2"
                size="sm"
                @click="openGenerate(true)"
              >
                Susun ulang
              </BaseButton>
              <BaseButton size="sm" @click="resetOpen = true"
                >Reset bagan</BaseButton
              >
            </div>
          </div>
          <BracketView
            :rounds="bracket.rounds"
            :interactive="canManage"
            @open="openMatch"
          />
          <p v-if="canManage" class="mt-3 text-xs text-muted">
            Klik sebuah pertandingan untuk memulai LIVE, mengisi skor,
            mengoreksi hasil, atau mengatur jadwal.
          </p>
        </BaseCard>
        <div
          v-else
          class="rounded-2xl border border-dashed border-field px-6 py-12 text-center"
        >
          <p class="text-base font-extrabold">Bagan belum disusun</p>
          <p class="mx-auto mt-2 max-w-md text-sm text-muted">
            {{
              tournament.teams_count >= 2
                ? canManage
                  ? "Tim sudah terdaftar. Susun bagan gugur saat daftar tim sudah final."
                  : "Tim sudah terdaftar. Bagan gugur disusun oleh Admin, ketua, koordinator, atau sekretaris."
                : "Bagan bisa disusun setelah minimal dua tim terdaftar."
            }}
          </p>
          <BaseButton
            v-if="canManage && tournament.teams_count >= 2"
            class="mt-5"
            variant="primary"
            @click="openGenerate(false)"
          >
            Susun bagan
          </BaseButton>
        </div>

        <!-- Tim peserta -->
        <BaseCard>
          <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-base font-extrabold">
              Tim peserta ({{ tournament.teams_count }})
            </h3>
            <div
              v-if="canManage && tournament.status === 'persiapan'"
              class="flex flex-wrap gap-2"
            >
              <BaseButton
                size="sm"
                :loading="templateDownloading"
                @click="downloadTemplate"
                >Unduh template</BaseButton
              >
              <BaseButton size="sm" @click="importOpen = true"
                >Import dari Excel</BaseButton
              >
              <BaseButton size="sm" @click="openAddTeam">Tambah tim</BaseButton>
            </div>
          </div>
          <TeamList
            :teams="tournament.teams"
            :can-manage="canManage"
            @edit="openEditTeam"
          />
          <p
            v-if="canManage && tournament.status !== 'persiapan'"
            class="mt-5 text-xs text-muted"
          >
            Tim terkunci setelah bagan disusun. Nama tim dan kapten masih bisa
            diperbaiki; untuk menambah atau menghapus tim, reset bagan dulu.
          </p>
        </BaseCard>

        <p class="text-xs leading-relaxed text-muted">
          Bagan gugur: pemenang tiap pertandingan maju ke ronde berikutnya. Tim
          yang mendapat bye lolos otomatis di ronde pertama. Semua panitia dapat
          melihat bagan; mengelolanya hanya untuk Admin, ketua, koordinator, dan
          sekretaris.
        </p>
      </template>
    </template>

    <TournamentFormModal
      v-model="tournamentFormOpen"
      :event="event"
      :tournament="editingTournament"
      @saved="onTournamentSaved"
      @deleted="onTournamentDeleted"
    />
    <TeamFormModal
      v-if="tournament"
      v-model="teamFormOpen"
      :tournament="tournament"
      :team="editingTeam"
      @saved="onSaved"
    />
    <ImportTeamsModal
      v-if="tournament"
      v-model="importOpen"
      :tournament="tournament"
      @done="onSaved"
    />
    <GenerateBracketModal
      v-if="tournament"
      v-model="generateOpen"
      :tournament="tournament"
      :regenerate="regenerate"
      @done="onSaved"
    />
    <MatchDialog
      v-model="matchOpen"
      :match="activeMatch"
      :round-name="activeRound?.name ?? ''"
      :tournament-name="tournament?.name ?? ''"
      @changed="onSaved"
    />

    <BaseModal v-model="resetOpen" title="Reset bagan?" width="max-w-[480px]">
      <p class="text-sm leading-relaxed text-muted">
        <template v-if="bracket?.has_played">
          Semua pertandingan dan skor di bagan ini akan dihapus. Tim tetap
          terdaftar dan turnamen kembali ke Persiapan. Tindakan ini tidak bisa
          dibatalkan.
        </template>
        <template v-else
          >Bagan akan dihapus dan bisa disusun ulang. Tim tetap
          terdaftar.</template
        >
      </p>
      <template #footer>
        <BaseButton @click="resetOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="resetting" @click="confirmReset"
          >Reset bagan</BaseButton
        >
      </template>
    </BaseModal>
  </div>
</template>
