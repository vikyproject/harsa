<script setup>
import { computed, useAttrs, useId } from "vue";

defineOptions({ inheritAttrs: false });

defineProps({
  label: String,
  error: String,
  hint: String,
  required: Boolean,
  disabled: Boolean,
  placeholder: { type: String, default: "0" },
});

const model = defineModel(); // angka atau null
const attrs = useAttrs();
const id = useId();

const formatter = new Intl.NumberFormat("id-ID");
const MAX_DIGITS = 12; // sama dengan batas di server

const display = computed(() =>
  model.value === null || model.value === undefined || model.value === ""
    ? ""
    : formatter.format(model.value),
);

// class dan style dipasang di pembungkus, atribut lain diteruskan ke input
const inputAttrs = computed(() => {
  const { class: _class, style: _style, ...rest } = attrs;
  return rest;
});

function onInput(event) {
  const digits = event.target.value.replace(/\D/g, "").slice(0, MAX_DIGITS);
  model.value = digits === "" ? null : Number(digits);
  event.target.value = digits === "" ? "" : formatter.format(Number(digits));
}
</script>

<template>
  <div :class="attrs.class" :style="attrs.style">
    <label v-if="label" :for="id" class="mb-1.5 block text-[13px] font-bold">
      {{ label }}<span v-if="required" class="text-danger"> *</span>
    </label>
    <div
      class="flex h-12 overflow-hidden rounded-[10px] border focus-within:ring-2 focus-within:ring-primary/30"
      :class="[
        error ? 'border-danger' : 'border-field focus-within:border-primary',
        disabled ? 'bg-canvas' : 'bg-surface',
      ]"
    >
      <span
        class="flex w-13 shrink-0 items-center justify-center border-r border-line text-sm font-semibold text-muted"
      >
        Rp
      </span>
      <input
        :id="id"
        v-bind="inputAttrs"
        type="text"
        inputmode="numeric"
        autocomplete="off"
        :value="display"
        :placeholder="placeholder"
        :disabled="disabled"
        class="min-w-0 flex-1 bg-transparent px-4 text-sm placeholder:text-faint focus:outline-none disabled:text-faint"
        @input="onInput"
      />
    </div>
    <p v-if="error" class="mt-1.5 text-xs text-danger">{{ error }}</p>
    <p v-else-if="hint" class="mt-1.5 text-xs text-muted">{{ hint }}</p>
  </div>
</template>
