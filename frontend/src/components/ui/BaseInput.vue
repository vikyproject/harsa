<script setup>
import { computed, useAttrs, useId, useSlots } from "vue";

defineOptions({ inheritAttrs: false });

const props = defineProps({
  label: String,
  error: String,
  hint: String,
  type: { type: String, default: "text" },
  placeholder: String,
  required: Boolean,
  disabled: Boolean,
  multiline: Boolean,
  rows: { type: Number, default: 3 },
});

const model = defineModel();
const attrs = useAttrs();
const slots = useSlots();
const id = useId();

// class dan style dipasang di pembungkus, atribut lain diteruskan ke input
const inputAttrs = computed(() => {
  const { class: _class, style: _style, ...rest } = attrs;
  return rest;
});

const fieldClass = computed(() => [
  "w-full rounded-[10px] border bg-surface px-4 text-sm placeholder:text-faint",
  "focus:outline-none focus:ring-2 focus:ring-primary/30",
  "disabled:bg-canvas disabled:text-faint",
  props.multiline ? "py-3" : "h-12",
  slots.suffix ? "pr-12" : "",
  props.error ? "border-danger" : "border-field focus:border-primary",
]);
</script>

<template>
  <div :class="attrs.class" :style="attrs.style">
    <label v-if="label" :for="id" class="mb-1.5 block text-[13px] font-bold">
      {{ label }}<span v-if="required" class="text-danger"> *</span>
    </label>
    <div class="relative">
      <textarea
        v-if="multiline"
        :id="id"
        v-model="model"
        v-bind="inputAttrs"
        :rows="rows"
        :placeholder="placeholder"
        :disabled="disabled"
        :class="fieldClass"
      />
      <input
        v-else
        :id="id"
        v-model="model"
        v-bind="inputAttrs"
        :type="type"
        :placeholder="placeholder"
        :disabled="disabled"
        :class="fieldClass"
      />
      <div
        v-if="$slots.suffix"
        class="absolute inset-y-0 right-0 flex items-center pr-2"
      >
        <slot name="suffix" />
      </div>
    </div>
    <p v-if="error" class="mt-1.5 text-xs text-danger">{{ error }}</p>
    <p v-else-if="hint" class="mt-1.5 text-xs text-muted">{{ hint }}</p>
  </div>
</template>
