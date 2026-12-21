<script setup>
import { computed } from "vue";

const props = defineProps({
  name: { type: String, default: "" },
  size: { type: Number, default: 36 },
  muted: Boolean,
});

const initials = computed(() =>
  props.name
    .split(" ")
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word[0])
    .join("")
    .toUpperCase(),
);
</script>

<template>
  <span
    class="inline-flex shrink-0 items-center justify-center rounded-full font-bold"
    :class="muted ? 'bg-soft text-faint' : 'bg-primary-tint text-primary-dark'"
    :style="{
      width: size + 'px',
      height: size + 'px',
      fontSize: size * 0.36 + 'px',
    }"
  >
    {{ initials }}
  </span>
</template>
