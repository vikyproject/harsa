<script setup>
defineProps({
  tokens: { type: Array, default: () => [] },
});
const emit = defineEmits(["cite"]);
</script>

<template>
  <template v-for="(token, index) in tokens" :key="index">
    <strong v-if="token.type === 'bold'" class="font-bold">{{
      token.text
    }}</strong>
    <span
      v-else-if="token.type === 'cite'"
      class="mx-0.5 inline-flex gap-0.5 align-baseline"
    >
      <button
        v-for="number in token.numbers"
        :key="number"
        type="button"
        class="inline-flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-primary-tint px-1 text-[11px] leading-none font-extrabold text-primary-dark transition hover:bg-primary hover:text-white"
        :aria-label="`Sumber ${number}`"
        @click="emit('cite', number)"
      >
        {{ number }}
      </button>
    </span>
    <template v-else>{{ token.text }}</template>
  </template>
</template>
