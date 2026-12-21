<script setup>
defineProps({ id: { type: [String, Number], required: true } });

const tabs = [
  { name: "event-detail", label: "Ringkasan" },
  { name: "event-panitia", label: "Panitia" },
  { name: "event-sponsorship", label: "Sponsorship" },
  { name: "event-financial", label: "Financial" },
  { name: "event-tournament", label: "Tournament" },
  { name: "event-dokumen", label: "Dokumen" },
  { name: "event-risiko", label: "Risiko" },
  { name: "event-analytics", label: "Analytics" },
];
</script>

<template>
  <nav
    class="flex gap-8 overflow-x-auto border-b border-line"
    aria-label="Tab event"
  >
    <RouterLink
      v-for="tab in tabs"
      :key="tab.name"
      :to="{ name: tab.name, params: { id } }"
      custom
      v-slot="{ href, navigate, isExactActive }"
    >
      <a
        :href="href"
        class="-mb-px shrink-0 border-b-[3px] pb-3 text-[15px] whitespace-nowrap transition"
        :class="
          isExactActive
            ? 'border-primary font-bold text-ink'
            : 'border-transparent font-medium text-muted hover:text-ink'
        "
        @click="navigate"
      >
        {{ tab.label }}
      </a>
    </RouterLink>
  </nav>
</template>
