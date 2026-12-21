<script setup>
const model = defineModel({ type: Boolean });
defineProps({ disabled: Boolean });
</script>

<template>
  <button
    type="button"
    role="switch"
    :aria-checked="model"
    :disabled="disabled"
    class="relative h-[22px] w-10 shrink-0 rounded-full transition disabled:opacity-50"
    :class="model ? 'bg-primary' : 'bg-field'"
    @click="model = !model"
  >
    <span
      class="absolute top-[3px] size-4 rounded-full bg-white transition-all"
      :class="model ? 'left-[21px]' : 'left-[3px]'"
    />
  </button>
</template>
