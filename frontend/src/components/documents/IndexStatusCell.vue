<script setup>
import { computed } from "vue";
import BasePill from "@/components/ui/BasePill.vue";
import { INDEX_STATUS, formatDateTime } from "@/utils/format";

const props = defineProps({
  doc: { type: Object, required: true },
  busy: Boolean,
});
const emit = defineEmits(["index"]);

const meta = computed(() => INDEX_STATUS[props.doc.index_status]);
const queued = computed(() => props.doc.index_status === "antre");

// Hanya pengelola dokumen; dokumen rahasia tidak diindeks; dokumen yang sedang antre tidak bisa dipicu lagi
const canIndex = computed(
  () =>
    !!props.doc.abilities?.can_manage &&
    !props.doc.is_confidential &&
    !queued.value,
);

const label = computed(
  () =>
    ({ belum: "Indeks", gagal: "Coba lagi", terindeks: "Indeks ulang" })[
      props.doc.index_status
    ] ?? "Indeks",
);

// index_error hanya dikirim server untuk pengelola dokumen
const note = computed(() => props.doc.index_error || "");
const noteClass = computed(
  () =>
    ({ gagal: "text-danger", antre: "text-gold-ink" })[
      props.doc.index_status
    ] ?? "text-muted",
);
</script>

<template>
  <div class="min-w-37.5">
    <div class="flex items-center gap-2">
      <BasePill :tone="meta.tone">{{ meta.label }}</BasePill>
      <span
        v-if="queued"
        class="size-3.5 animate-spin rounded-full border-2 border-gold-ink border-t-transparent"
        role="status"
        aria-label="Sedang diproses"
      />
    </div>

    <p
      v-if="doc.index_status === 'terindeks' && doc.indexed_at"
      class="mt-1 text-xs text-faint"
    >
      {{ formatDateTime(doc.indexed_at) }}
    </p>
    <p
      v-else-if="doc.index_status === 'dikecualikan'"
      class="mt-1 text-xs text-faint"
    >
      Rahasia, tidak dibaca AI
    </p>

    <p
      v-if="note"
      class="mt-1 max-w-65 text-xs leading-snug"
      :class="noteClass"
    >
      {{ note }}
    </p>

    <button
      v-if="canIndex"
      type="button"
      class="mt-1.5 text-[13px] font-bold text-primary hover:underline disabled:opacity-50"
      :disabled="busy"
      @click="emit('index', doc)"
    >
      {{ busy ? "Memproses..." : label }}
    </button>
  </div>
</template>
