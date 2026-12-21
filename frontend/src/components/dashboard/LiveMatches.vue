<script setup>
import { RouterLink } from "vue-router";

defineProps({
  matches: { type: Array, default: () => [] },
});
</script>

<template>
  <section
    class="rounded-2xl border border-gold/50 bg-gold-tint p-5"
    aria-label="Pertandingan LIVE"
  >
    <div class="flex items-center gap-3">
      <span
        class="rounded-full bg-gold px-2.5 py-1 text-[11px] font-extrabold tracking-wide text-sidebar"
        >LIVE</span
      >
      <h2 class="text-base font-extrabold text-gold-ink">
        {{ matches.length }} pertandingan sedang berlangsung
      </h2>
    </div>

    <ul class="mt-4 grid gap-3 md:grid-cols-2">
      <li
        v-for="match in matches"
        :key="match.match_id"
        class="rounded-xl bg-surface p-4"
      >
        <p class="truncate text-xs text-muted">
          {{ match.tournament }} &middot; {{ match.round_name }} &middot;
          {{ match.event.name }}
        </p>
        <div
          class="mt-2 flex items-center justify-between gap-3 text-sm font-bold"
        >
          <span
            class="min-w-0 flex-1 truncate"
            :class="match.team_a ? '' : 'font-medium text-faint italic'"
          >
            {{ match.team_a ?? "Menunggu tim" }}
          </span>
          <span
            class="shrink-0 rounded-lg bg-canvas px-3 py-1 text-base font-extrabold tabular-nums"
          >
            {{ match.score_a ?? "-" }} : {{ match.score_b ?? "-" }}
          </span>
          <span
            class="min-w-0 flex-1 truncate text-right"
            :class="match.team_b ? '' : 'font-medium text-faint italic'"
          >
            {{ match.team_b ?? "Menunggu tim" }}
          </span>
        </div>
        <RouterLink
          :to="{
            name: 'event-tournament',
            params: { id: match.event.event_id },
          }"
          class="mt-3 inline-block text-[13px] font-bold text-primary hover:underline"
        >
          Buka bagan
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
