<script setup>
import { RouterLink } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";
import { formatDate, formatLocalDateTime, relativeDay } from "@/utils/format";

defineProps({
  items: { type: Array, default: () => [] },
});

function whenText(item) {
  return item.kind === "event"
    ? `Mulai ${formatDate(item.at)}`
    : formatLocalDateTime(item.at);
}

function target(item) {
  return {
    name: item.kind === "event" ? "event-detail" : "event-tournament",
    params: { id: item.event_id },
  };
}
</script>

<template>
  <BaseCard>
    <h2 class="text-base font-extrabold">Jadwal terdekat</h2>
    <p class="mt-1 text-xs text-muted">
      Event dalam 30 hari dan pertandingan terjadwal dalam 14 hari.
    </p>

    <p v-if="!items.length" class="mt-6 text-sm text-muted">
      Belum ada jadwal dalam waktu dekat.
    </p>

    <ul v-else class="mt-5 space-y-4">
      <li
        v-for="(item, index) in items"
        :key="`${item.kind}-${item.match_id ?? item.event_id}-${index}`"
        class="flex gap-3"
      >
        <span
          class="mt-0.5 h-fit w-19.5 shrink-0 rounded-lg px-2 py-1.5 text-center text-[11px] leading-tight font-extrabold"
          :class="
            item.kind === 'event'
              ? 'bg-primary-tint text-primary-dark'
              : 'bg-gold-tint text-gold-ink'
          "
        >
          {{ relativeDay(item.at) }}
        </span>
        <div class="min-w-0">
          <RouterLink
            :to="target(item)"
            class="block truncate text-sm font-bold hover:underline"
            >{{ item.title }}</RouterLink
          >
          <p class="truncate text-xs text-muted">{{ whenText(item) }}</p>
          <p v-if="item.subtitle" class="truncate text-xs text-faint">
            {{ item.subtitle }}
          </p>
        </div>
      </li>
    </ul>
  </BaseCard>
</template>
