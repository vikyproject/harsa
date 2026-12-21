<script setup>
defineProps({ name: { type: String, required: true } });
</script>

<template>
  <svg
    width="18"
    height="18"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.8"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <template v-if="name === 'dashboard'">
      <rect x="3" y="3" width="7" height="7" rx="2" />
      <rect x="14" y="3" width="7" height="7" rx="2" />
      <rect x="3" y="14" width="7" height="7" rx="2" />
      <rect x="14" y="14" width="7" height="7" rx="2" />
    </template>
    <template v-else-if="name === 'events'">
      <rect x="3" y="5" width="18" height="16" rx="3" />
      <path d="M3 10h18M8 3v4M16 3v4" />
    </template>
    <template v-else-if="name === 'dokumen'">
      <path d="M6 3h8l4 4v14H6z" />
      <path d="M14 3v4h4" />
    </template>
    <template v-else-if="name === 'kb'">
      <circle cx="12" cy="12" r="9" />
      <path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7" />
      <path d="M12 17h.01" />
    </template>
    <template v-else-if="name === 'analytics'">
      <path d="M5 20V12M12 20V5M19 20v-6" />
    </template>
    <template v-else-if="name === 'sponsor'">
      <path
        d="M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.5 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"
      />
    </template>
    <template v-else-if="name === 'users'">
      <circle cx="12" cy="8" r="4" />
      <path d="M4 21c1-4.5 4.2-6.5 8-6.5s7 2 8 6.5" />
    </template>
    <template v-else-if="name === 'organisasi'">
      <rect x="4" y="3" width="16" height="18" rx="2" />
      <path d="M8 8h8M8 12h8M8 16h5" />
    </template>
    <template v-else-if="name === 'logs'">
      <path d="M9 6h11M9 12h11M9 18h11" />
      <path d="M4.5 6h.01M4.5 12h.01M4.5 18h.01" />
    </template>
  </svg>
</template>
