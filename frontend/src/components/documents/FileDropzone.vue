<script setup>
import { computed, ref } from "vue";
import { formatFileSize } from "@/utils/format";

const file = defineModel(); // File atau null
const props = defineProps({
  error: String,
  compact: Boolean,
  // Aturan berkas. Bawaannya untuk unggahan Dokumen.
  allowed: {
    type: Array,
    default: () => [
      "pdf",
      "doc",
      "docx",
      "xls",
      "xlsx",
      "ppt",
      "pptx",
      "txt",
      "csv",
      "png",
      "jpg",
      "jpeg",
    ],
  },
  maxMb: { type: Number, default: 20 },
  typesLabel: {
    type: String,
    default: "PDF, Word, Excel, PowerPoint, teks, CSV, atau gambar PNG dan JPG",
  },
  hint: {
    type: String,
    default:
      "PDF, Word, Excel, PowerPoint, teks, CSV, atau gambar. Maksimal 20 MB.",
  },
});

const input = ref(null);
const dragging = ref(false);
const localError = ref("");

const accept = computed(() =>
  props.allowed.map((extension) => `.${extension}`).join(","),
);
const maxBytes = computed(() => props.maxMb * 1024 * 1024);

function pick(chosen) {
  localError.value = "";
  if (!chosen) return;

  const extension = chosen.name.split(".").pop().toLowerCase();
  if (!props.allowed.includes(extension)) {
    localError.value = `Jenis berkas tidak didukung. Gunakan ${props.typesLabel}.`;
    return;
  }
  if (chosen.size > maxBytes.value) {
    localError.value = `Ukuran berkas maksimal ${props.maxMb} MB.`;
    return;
  }
  file.value = chosen;
}

function onChange(event) {
  pick(event.target.files?.[0]);
  event.target.value = ""; // agar berkas yang sama bisa dipilih ulang
}

function onDrop(event) {
  dragging.value = false;
  pick(event.dataTransfer?.files?.[0]);
}
</script>

<template>
  <div>
    <input
      ref="input"
      type="file"
      class="hidden"
      :accept="accept"
      @change="onChange"
    />

    <div
      v-if="file"
      class="flex items-center gap-4 rounded-xl border border-field bg-surface p-4"
    >
      <span
        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-primary"
      >
        <svg
          width="20"
          height="20"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M6 3h8l4 4v14H6z" />
          <path d="M14 3v4h4" />
        </svg>
      </span>
      <div class="min-w-0 flex-1 leading-tight">
        <p class="truncate text-sm font-bold">{{ file.name }}</p>
        <p class="mt-0.5 text-xs text-muted">{{ formatFileSize(file.size) }}</p>
      </div>
      <button
        type="button"
        class="text-sm font-bold text-primary hover:underline"
        @click="input.click()"
      >
        Ganti
      </button>
      <button
        type="button"
        class="text-sm font-bold text-danger hover:underline"
        @click="file = null"
      >
        Hapus
      </button>
    </div>

    <button
      v-else
      type="button"
      class="flex w-full items-center gap-4 rounded-xl border-[1.5px] border-dashed bg-canvas text-left transition"
      :class="[
        dragging
          ? 'border-primary bg-primary-tint'
          : 'border-[#b6c2bb] hover:bg-soft',
        compact ? 'p-4' : 'p-5',
      ]"
      @click="input.click()"
      @dragover.prevent="dragging = true"
      @dragleave.prevent="dragging = false"
      @drop.prevent="onDrop"
    >
      <span
        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-primary"
      >
        <svg
          width="20"
          height="20"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M12 16V5M7 9l5-5 5 5" />
          <path d="M5 19h14" />
        </svg>
      </span>
      <span class="leading-tight">
        <span class="block text-sm font-bold"
          >Seret berkas ke sini atau pilih dari komputer</span
        >
        <span class="mt-1 block text-xs text-muted">{{ hint }}</span>
      </span>
    </button>

    <p v-if="localError || error" class="mt-1.5 text-xs text-danger">
      {{ localError || error }}
    </p>
  </div>
</template>
