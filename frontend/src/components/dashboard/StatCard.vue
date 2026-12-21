<script setup>
import { computed } from "vue";
import { RouterLink } from "vue-router";

const props = defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], required: true },
  sub: { type: String, default: "" },
  to: { type: Object, default: null },
  tone: { type: String, default: "default" }, // default | danger | warn
  progress: { type: Number, default: null }, // persen, 0 sampai 100+
  hint: { type: String, default: "" }, // keterangan lengkap saat kursor diarahkan ke angka
});

const valueClass = computed(
  () => ({ danger: "text-danger", warn: "text-warn" })[props.tone] ?? "",
);
const barClass = computed(() =>
  props.tone === "danger"
    ? "bg-danger"
    : props.tone === "warn"
      ? "bg-warn"
      : "bg-primary",
);
</script>

<template>
  <component
    :is="to ? RouterLink : 'div'"
    :to="to ?? undefined"
    class="block rounded-2xl border border-line bg-surface p-6 transition"
    :class="to ? 'hover:border-primary/50' : ''"
  >
    <p class="text-[13px] font-medium text-muted">{{ label }}</p>
    <p
      class="mt-2 text-[26px] leading-none font-extrabold"
      :class="valueClass"
      :title="hint || undefined"
    >
      {{ value }}
    </p>
    <div
      v-if="progress !== null"
      class="mt-3.5 h-1.5 overflow-hidden rounded-full bg-line"
      aria-hidden="true"
    >
      <div
        class="h-full rounded-full"
        :class="barClass"
        :style="{ width: Math.min(progress, 100) + '%' }"
      />
    </div>
    <p v-if="sub" class="mt-2.5 text-xs text-muted">{{ sub }}</p>
  </component>
</template>
