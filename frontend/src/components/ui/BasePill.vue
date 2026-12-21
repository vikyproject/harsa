<script setup>
import { computed } from "vue";

const props = defineProps({
  tone: { type: String, default: "soft" },
});

const classes = computed(
  () =>
    ({
      soft: "bg-soft text-muted",
      primary: "bg-primary-tint text-primary-dark",
      gold: "bg-gold-tint text-gold-ink",
      warn: "bg-warn-tint text-warn",
      danger: "bg-danger-tint text-danger",
    })[props.tone],
);
</script>

<template>
  <span
    class="inline-flex h-7 items-center rounded-full px-3 text-xs font-bold whitespace-nowrap"
    :class="classes"
  >
    <slot />
  </span>
</template>
