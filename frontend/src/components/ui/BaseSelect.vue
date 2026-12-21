<script setup>
import { computed, useAttrs, useId } from "vue";

defineOptions({ inheritAttrs: false });

const props = defineProps({
  label: String,
  error: String,
  hint: String,
  required: Boolean,
  disabled: Boolean,
  size: { type: String, default: "md" },
  options: { type: Array, default: () => [] }, // [{ value, label }]
});

const model = defineModel();
const attrs = useAttrs();
const id = useId();

const selectAttrs = computed(() => {
  const { class: _class, style: _style, ...rest } = attrs;
  return rest;
});

const fieldClass = computed(() => [
  "w-full appearance-none rounded-[10px] border bg-surface pr-10 pl-4 text-sm",
  "focus:outline-none focus:ring-2 focus:ring-primary/30",
  "disabled:bg-canvas disabled:text-faint",
  props.size === "sm" ? "h-10" : "h-12",
  props.error ? "border-danger" : "border-field focus:border-primary",
]);
</script>

<template>
  <div :class="attrs.class" :style="attrs.style">
    <label v-if="label" :for="id" class="mb-1.5 block text-[13px] font-bold">
      {{ label }}<span v-if="required" class="text-danger"> *</span>
    </label>
    <div class="relative">
      <select
        :id="id"
        v-model="model"
        v-bind="selectAttrs"
        :disabled="disabled"
        :class="fieldClass"
      >
        <option
          v-for="option in options"
          :key="option.value"
          :value="option.value"
        >
          {{ option.label }}
        </option>
      </select>
      <svg
        class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-muted"
        width="16"
        height="16"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M6 9l6 6 6-6" />
      </svg>
    </div>
    <p v-if="error" class="mt-1.5 text-xs text-danger">{{ error }}</p>
    <p v-else-if="hint" class="mt-1.5 text-xs text-muted">{{ hint }}</p>
  </div>
</template>
