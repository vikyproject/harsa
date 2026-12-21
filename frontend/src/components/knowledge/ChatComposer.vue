<script setup>
import { nextTick, onMounted, ref, watch } from "vue";

const model = defineModel({ type: String, default: "" });
const props = defineProps({
  disabled: Boolean,
  max: { type: Number, default: 500 },
  placeholder: { type: String, default: "" },
});
const emit = defineEmits(["send"]);

const el = ref(null);

// Kotak membesar mengikuti isi, paling tinggi sekitar enam baris
function resize() {
  const textarea = el.value;
  if (!textarea) return;
  textarea.style.height = "auto";
  textarea.style.height = `${Math.min(textarea.scrollHeight, 140)}px`;
}

watch(model, () => nextTick(resize));
onMounted(resize);

function onKeydown(event) {
  // Enter mengirim; Shift+Enter baris baru; saat mengetik dengan IME, Enter hanya memilih huruf
  if (event.key === "Enter" && !event.shiftKey && !event.isComposing) {
    event.preventDefault();
    emit("send");
  }
}

defineExpose({ focus: () => el.value?.focus() });
</script>

<template>
  <div
    class="rounded-2xl border border-field bg-surface p-2 focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/30"
  >
    <div class="flex items-end gap-2">
      <textarea
        ref="el"
        v-model="model"
        rows="1"
        :maxlength="max"
        :placeholder="placeholder"
        aria-label="Pertanyaan"
        class="min-h-10 flex-1 resize-none bg-transparent px-3 py-2 text-[15px] placeholder:text-faint focus:outline-none"
        @keydown="onKeydown"
      />
      <button
        type="button"
        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary text-white transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="disabled || model.trim().length < 3"
        aria-label="Kirim pertanyaan"
        @click="emit('send')"
      >
        <svg
          width="18"
          height="18"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
      </button>
    </div>
    <p
      v-if="model.length > max * 0.8"
      class="px-3 pb-1 text-right text-xs"
      :class="model.length >= max ? 'text-danger' : 'text-faint'"
    >
      {{ model.length }} / {{ max }}
    </p>
  </div>
</template>
