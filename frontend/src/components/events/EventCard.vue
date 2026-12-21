<script setup>
import { computed } from "vue";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BasePill from "@/components/ui/BasePill.vue";
import {
  POSITION_LABELS,
  STATUS_META,
  durationDays,
  formatDateRange,
} from "@/utils/format";

const props = defineProps({
  event: { type: Object, required: true },
});

const status = computed(
  () => STATUS_META[props.event.status] ?? STATUS_META.draft,
);
// Admin yang bukan panitia event ini tidak punya jabatan, jadi ditulis "Admin"
const myRole = computed(() =>
  props.event.my_position ? POSITION_LABELS[props.event.my_position] : "Admin",
);
</script>

<template>
  <RouterLink
    :to="{ name: 'event-detail', params: { id: event.event_id } }"
    class="flex flex-col rounded-2xl border border-line bg-surface p-6 transition hover:border-primary/50"
  >
    <div>
      <BasePill :tone="status.tone">{{ status.label }}</BasePill>
    </div>

    <h3 class="mt-4 text-lg leading-snug font-extrabold">{{ event.name }}</h3>
    <p class="mt-1.5 text-[13px] text-muted">
      {{ formatDateRange(event.start_date, event.end_date) }}
      <template v-if="event.location">
        &nbsp;|&nbsp; {{ event.location }}</template
      >
    </p>

    <dl class="mt-5 grid grid-cols-3 gap-3 border-t border-line pt-5">
      <div>
        <dt class="text-xs text-muted">Panitia</dt>
        <dd class="mt-1 text-xl font-extrabold">{{ event.committee_count }}</dd>
      </div>
      <div>
        <dt class="text-xs text-muted">Durasi</dt>
        <dd class="mt-1 text-xl font-extrabold">
          {{ durationDays(event.start_date, event.end_date) }} hari
        </dd>
      </div>
      <div>
        <dt class="text-xs text-muted">Jabatanmu</dt>
        <dd class="mt-1 truncate text-base leading-7 font-extrabold">
          {{ myRole }}
        </dd>
      </div>
    </dl>

    <div
      class="mt-5 flex items-center justify-between gap-3 border-t border-line pt-4"
    >
      <div v-if="event.ketua" class="flex min-w-0 items-center gap-2.5">
        <BaseAvatar :name="event.ketua.name" :size="28" />
        <div class="min-w-0 leading-tight">
          <p class="text-[11px] text-muted">Ketua</p>
          <p class="truncate text-[13px] font-bold">{{ event.ketua.name }}</p>
        </div>
      </div>
      <p v-else class="text-[13px] text-faint">Belum ada ketua</p>
      <span class="shrink-0 text-sm font-bold text-primary">Buka event</span>
    </div>
  </RouterLink>
</template>
