<script setup>
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import { POSITION_LABELS, formatDateRange } from "@/utils/format";

defineProps({
  running: { type: Array, default: () => [] },
  runningTotal: { type: Number, default: 0 },
});
</script>

<template>
  <BaseCard>
    <div class="flex items-center justify-between gap-3">
      <h2 class="text-base font-extrabold">Event berjalan</h2>
      <RouterLink
        :to="{ name: 'events' }"
        class="text-[13px] font-bold text-primary hover:underline"
        >Semua event</RouterLink
      >
    </div>

    <p v-if="!running.length" class="mt-6 text-sm text-muted">
      Tidak ada event yang sedang berjalan.
    </p>

    <ul v-else class="mt-5 space-y-4">
      <li
        v-for="event in running"
        :key="event.event_id"
        class="min-w-0 border-b border-line pb-4 last:border-0 last:pb-0"
      >
        <RouterLink
          :to="{ name: 'event-detail', params: { id: event.event_id } }"
          class="font-bold hover:underline"
        >
          {{ event.name }}
        </RouterLink>
        <p class="mt-1 text-xs text-muted">
          {{ formatDateRange(event.start_date, event.end_date) }}
          <template v-if="event.location">
            &middot; {{ event.location }}</template
          >
        </p>
        <p class="mt-1 text-xs text-muted">
          <template v-if="event.ketua"
            >Ketua: {{ event.ketua }} &middot;
          </template>
          {{ event.committee_count }} panitia
          <template v-if="event.my_position">
            &middot; Jabatanmu:
            <strong class="text-ink">{{
              POSITION_LABELS[event.my_position]
            }}</strong></template
          >
        </p>
      </li>
    </ul>

    <p v-if="runningTotal > running.length" class="mt-4 text-xs text-muted">
      dan {{ runningTotal - running.length }} event berjalan lainnya.
    </p>
  </BaseCard>
</template>
