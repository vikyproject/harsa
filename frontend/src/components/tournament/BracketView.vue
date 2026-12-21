<script setup>
import MatchCard from "@/components/tournament/MatchCard.vue";

defineProps({
  rounds: { type: Array, default: () => [] },
  interactive: Boolean,
});
const emit = defineEmits(["open"]);

const BASE = 116; // tinggi satu slot pertandingan di ronde 1 (px)
const CONNECTOR = 44; // lebar garis penghubung (px)
const CARD = 240; // lebar kartu (px), sama dengan MatchCard

function slotHeight(round) {
  return BASE * 2 ** (round - 1);
}
</script>

<template>
  <div class="overflow-x-auto pb-3">
    <div class="flex w-max">
      <div v-for="(round, index) in rounds" :key="round.round" class="shrink-0">
        <div
          class="mb-2 flex h-8 items-center"
          :style="{ width: CARD + CONNECTOR + 'px' }"
        >
          <span
            class="text-xs font-extrabold tracking-wide text-muted uppercase"
            >{{ round.name }}</span
          >
        </div>

        <div
          v-for="match in round.matches"
          :key="match.match_id"
          class="flex items-center"
          :style="{ height: slotHeight(round.round) + 'px' }"
        >
          <MatchCard
            :match="match"
            :interactive="interactive"
            @open="emit('open', $event)"
          />

          <!-- Garis penghubung ke pertandingan berikutnya -->
          <div
            v-if="index < rounds.length - 1"
            class="relative h-full shrink-0"
            :style="{ width: CONNECTOR + 'px' }"
          >
            <span
              class="absolute top-1/2 left-0 -mt-px w-1/2 border-t-2 border-field"
            />
            <span
              class="absolute left-1/2 -ml-px w-0 border-l-2 border-field"
              :class="
                match.position % 2 === 1
                  ? 'top-1/2 bottom-0'
                  : 'top-0 bottom-1/2'
              "
            />
            <span
              v-if="match.position % 2 === 1"
              class="absolute right-0 bottom-0 left-1/2 -mb-px border-t-2 border-field"
            />
          </div>
          <div v-else class="shrink-0" :style="{ width: CONNECTOR + 'px' }" />
        </div>
      </div>
    </div>
  </div>
</template>
