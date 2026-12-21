<script setup>
import { computed } from "vue";
import { formatLocalDateTime } from "@/utils/format";

const props = defineProps({
  match: { type: Object, required: true },
  interactive: Boolean, // kartu bisa diklik untuk mengisi skor (pengelola)
});
const emit = defineEmits(["open"]);

const live = computed(() => props.match.status === "berlangsung");
// Pertandingan bye tidak punya apa pun untuk diisi
const clickable = computed(() => props.interactive && !props.match.is_bye);

const headerText = computed(() => {
  const m = props.match;
  if (m.is_bye) return "Bye";
  if (m.status === "selesai") return "Selesai";
  if (m.status === "berlangsung")
    return m.scheduled_at
      ? formatLocalDateTime(m.scheduled_at)
      : "Sedang berlangsung";
  if (!m.is_ready) return "Menunggu tim";
  return m.scheduled_at
    ? formatLocalDateTime(m.scheduled_at)
    : "Belum dijadwalkan";
});

function buildRow(team, score) {
  const winnerId = props.match.winner_id;
  return {
    team,
    score,
    winner: !!(winnerId && team && team.team_id === winnerId),
    loser: !!(winnerId && team && team.team_id !== winnerId),
    placeholder: props.match.is_bye ? "Bye" : "Menunggu pemenang",
  };
}

const rows = computed(() => [
  buildRow(props.match.team_a, props.match.score_a),
  buildRow(props.match.team_b, props.match.score_b),
]);
</script>

<template>
  <component
    :is="clickable ? 'button' : 'div'"
    :type="clickable ? 'button' : undefined"
    class="block w-60 shrink-0 overflow-hidden rounded-xl border bg-surface text-left"
    :class="[
      live ? 'border-gold ring-2 ring-gold/30' : 'border-line',
      clickable ? 'transition hover:border-primary/60' : '',
    ]"
    @click="clickable && emit('open', match)"
  >
    <div
      class="flex h-6 items-center justify-between bg-canvas px-3 text-[11px]"
    >
      <span class="truncate font-medium text-muted">{{ headerText }}</span>
      <span
        v-if="live"
        class="rounded-full bg-gold px-2 py-0.5 text-[10px] font-extrabold tracking-wide text-sidebar"
      >
        LIVE
      </span>
    </div>

    <div
      v-for="(row, index) in rows"
      :key="index"
      class="flex h-9 items-center gap-2 border-t border-line px-3 text-[13px]"
      :class="row.winner ? 'bg-primary-tint font-bold' : ''"
    >
      <span class="w-5 shrink-0 text-center text-[11px] text-faint">{{
        row.team?.seed ?? ""
      }}</span>
      <span
        class="min-w-0 flex-1 truncate"
        :class="[
          !row.team ? 'text-faint italic' : '',
          row.loser ? 'text-faint' : '',
        ]"
      >
        {{ row.team ? row.team.name : row.placeholder }}
      </span>
      <span
        class="w-6 shrink-0 text-right font-extrabold tabular-nums"
        :class="row.winner ? 'text-primary-dark' : 'text-muted'"
      >
        {{ row.score ?? "" }}
      </span>
    </div>
  </component>
</template>
