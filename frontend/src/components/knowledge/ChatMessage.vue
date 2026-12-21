<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import AnswerText from "@/components/knowledge/AnswerText.vue";
import SourceList from "@/components/knowledge/SourceList.vue";
import BaseButton from "@/components/ui/BaseButton.vue";

const props = defineProps({
  message: { type: Object, required: true },
});
const emit = defineEmits(["retry", "read"]);

const highlight = ref(null);
let highlightTimer;

// Klik penanda [n] di jawaban: sorot kartu sumbernya dan gulir ke sana
function onCite(number) {
  highlight.value = number;
  clearTimeout(highlightTimer);
  highlightTimer = setTimeout(() => (highlight.value = null), 2500);

  nextTick(() => {
    document
      .getElementById(`src-${props.message.id}-${number}`)
      ?.scrollIntoView({ behavior: "smooth", block: "nearest" });
  });
}

// Hitung mundur untuk tombol "Coba lagi" saat terkena batas laju
const now = ref(Date.now());
let ticker;
const remaining = computed(() =>
  props.message.retryAt
    ? Math.max(0, Math.ceil((props.message.retryAt - now.value) / 1000))
    : 0,
);

onMounted(() => {
  ticker = setInterval(() => {
    if (props.message.retryAt) now.value = Date.now();
  }, 1000);
});
onBeforeUnmount(() => {
  clearInterval(ticker);
  clearTimeout(highlightTimer);
});
</script>

<template>
  <!-- Pertanyaan pengguna -->
  <div v-if="message.role === 'user'" class="flex justify-end">
    <p
      class="max-w-[85%] rounded-2xl rounded-br-md bg-primary px-4 py-3 text-[15px] leading-relaxed whitespace-pre-wrap text-white"
    >
      {{ message.text }}
    </p>
  </div>

  <!-- Jawaban asisten -->
  <div v-else :id="`msg-${message.id}`" class="flex gap-3">
    <span
      class="mt-1 flex size-8 shrink-0 items-center justify-center rounded-full bg-sidebar text-gold"
    >
      <svg
        width="16"
        height="16"
        viewBox="0 0 24 24"
        fill="currentColor"
        aria-hidden="true"
      >
        <path
          d="M12 2l1.8 5.4L19 9l-5.2 1.6L12 16l-1.8-5.4L5 9l5.2-1.6zM19 14l.9 2.6L22.5 17.5l-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9z"
        />
      </svg>
    </span>

    <div class="min-w-0 flex-1">
      <!-- Memuat -->
      <div
        v-if="message.loading"
        class="rounded-2xl rounded-tl-md border border-line bg-surface px-5 py-4"
      >
        <p class="text-sm font-medium text-muted">
          Mencari di dokumen dan menyusun jawaban...
        </p>
        <div class="mt-3 space-y-2" aria-hidden="true">
          <div class="h-3 w-5/6 animate-pulse rounded bg-line" />
          <div class="h-3 w-4/6 animate-pulse rounded bg-line" />
          <div class="h-3 w-3/6 animate-pulse rounded bg-line" />
        </div>
      </div>

      <!-- Galat -->
      <div
        v-else-if="message.error"
        class="rounded-2xl rounded-tl-md bg-danger-tint px-5 py-4 text-sm text-danger"
        role="alert"
      >
        <p class="font-medium">{{ message.error }}</p>
        <BaseButton
          v-if="message.retryable"
          class="mt-3"
          size="sm"
          :disabled="remaining > 0"
          @click="emit('retry', message.id)"
        >
          {{ remaining > 0 ? `Coba lagi (${remaining} dtk)` : "Coba lagi" }}
        </BaseButton>
      </div>

      <!-- Jawaban -->
      <template v-else>
        <div
          class="rounded-2xl rounded-tl-md border px-5 py-4"
          :class="
            message.found ? 'border-line bg-surface' : 'border-field bg-canvas'
          "
        >
          <AnswerText
            :text="message.text"
            :source-count="message.sources.length"
            :muted="!message.found"
            @cite="onCite"
          />
          <p
            v-if="message.found && message.meta"
            class="mt-3 text-xs text-faint"
          >
            Dari {{ message.meta.chunks_used }} kutipan di
            {{ message.meta.documents_searched }} dokumen yang bisa kamu akses.
          </p>
        </div>

        <SourceList
          v-if="message.sources.length"
          class="mt-3"
          :message-id="message.id"
          :sources="message.sources"
          :highlight="highlight"
          @read="emit('read', $event)"
        />
      </template>
    </div>
  </div>
</template>
