<script setup>
defineProps({
  padded: { type: Boolean, default: true },
});
</script>

<template>
  <div
    class="min-w-0 w-full rounded-2xl border border-line bg-surface"
    :class="padded ? 'p-6' : ''"
  >
    <slot />
  </div>
</template>
