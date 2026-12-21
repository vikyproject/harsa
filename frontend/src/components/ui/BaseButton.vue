<script setup>
import { computed } from "vue";

const props = defineProps({
  variant: { type: String, default: "secondary" },
  size: { type: String, default: "md" },
  loading: Boolean,
  disabled: Boolean,
  type: { type: String, default: "button" },
});

const classes = computed(() => [
  "inline-flex items-center justify-center gap-2 rounded-[10px] font-bold transition",
  "focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40",
  "disabled:cursor-not-allowed disabled:opacity-50",
  props.size === "sm" ? "h-9 px-3 text-[13px]" : "h-11 px-5 text-sm",
  {
    primary: "bg-primary text-white hover:bg-primary-dark",
    secondary: "border border-field bg-surface text-ink hover:bg-canvas",
    danger: "bg-danger text-white hover:opacity-90",
    ghost: "text-primary hover:bg-primary-tint",
  }[props.variant],
]);
</script>

<template>
  <button :type="type" :class="classes" :disabled="disabled || loading">
    <span
      v-if="loading"
      class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
    />
    <slot />
  </button>
</template>
