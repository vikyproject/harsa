<script setup>
defineProps({
  teams: { type: Array, default: () => [] },
  canManage: Boolean,
});
const emit = defineEmits(["edit"]);
</script>

<template>
  <p v-if="!teams.length" class="text-sm text-muted">
    Belum ada tim terdaftar.
  </p>
  <ul v-else class="grid gap-x-8 gap-y-3 sm:grid-cols-2 xl:grid-cols-3">
    <li
      v-for="team in teams"
      :key="team.team_id"
      class="flex items-center gap-3"
    >
      <span
        class="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-extrabold"
        :class="
          team.seed ? 'bg-primary-tint text-primary-dark' : 'bg-soft text-faint'
        "
        :title="team.seed ? `Unggulan ${team.seed}` : 'Tanpa unggulan'"
      >
        {{ team.seed ?? "-" }}
      </span>
      <div class="min-w-0 flex-1 leading-tight">
        <p class="truncate text-sm font-bold">{{ team.name }}</p>
        <p class="truncate text-xs text-muted">
          {{
            team.captain_name
              ? `Kapten: ${team.captain_name}`
              : "Kapten belum diisi"
          }}
        </p>
      </div>
      <button
        v-if="canManage"
        type="button"
        class="shrink-0 text-sm font-bold text-primary hover:underline"
        @click="emit('edit', team)"
      >
        Ubah
      </button>
    </li>
  </ul>
</template>
