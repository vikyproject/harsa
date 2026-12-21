<script setup>
import { useToastStore } from "@/stores/toast";

const toast = useToastStore();
</script>

<template>
  <div
    class="pointer-events-none fixed right-6 bottom-6 z-60 flex w-80 flex-col gap-3"
  >
    <div
      v-for="item in toast.items"
      :key="item.id"
      class="pointer-events-auto flex items-start gap-3 rounded-xl border border-line border-l-4 bg-surface p-4 text-sm shadow-sm"
      :class="item.tone === 'error' ? 'border-l-danger' : 'border-l-primary'"
      role="status"
    >
      <p class="flex-1 font-medium">{{ item.message }}</p>
      <button
        type="button"
        class="text-lg leading-none text-faint hover:text-muted"
        aria-label="Tutup"
        @click="toast.remove(item.id)"
      >
        &times;
      </button>
    </div>
  </div>
</template>
