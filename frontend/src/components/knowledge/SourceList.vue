<script setup>
import { computed, ref } from "vue";
import { documentUrls } from "@/api/documents";
import { useToastStore } from "@/stores/toast";
import { downloadFile } from "@/utils/download";

const props = defineProps({
  sources: { type: Array, default: () => [] },
  messageId: { type: Number, required: true },
  highlight: { type: Number, default: null },
});
const emit = defineEmits(["read"]);

const toast = useToastStore();

const showOthers = ref(false);
const expanded = ref({}); // nomor sumber -> kutipan terbuka
const downloading = ref(null);

// Sumber yang dirujuk jawaban tampil dulu. Bila model tidak memberi penanda, semuanya tampil.
const cited = computed(() => props.sources.filter((source) => source.cited));
const primary = computed(() =>
  cited.value.length ? cited.value : props.sources,
);
const others = computed(() =>
  cited.value.length ? props.sources.filter((source) => !source.cited) : [],
);
const visible = computed(() =>
  showOthers.value ? [...primary.value, ...others.value] : primary.value,
);

function score(value) {
  return Number(value).toFixed(2).replace(".", ",");
}

function place(source) {
  return [
    source.category,
    source.event?.name,
    source.section,
    `v${source.version}`,
  ]
    .filter(Boolean)
    .join(" \u00b7 ");
}

async function download(source) {
  downloading.value = source.number;
  try {
    await downloadFile(documentUrls.download(source.document_id));
  } catch (error) {
    toast.error(error.message);
  } finally {
    downloading.value = null;
  }
}
</script>

<template>
  <div>
    <p class="mb-2 text-xs font-bold tracking-wide text-muted uppercase">
      Sumber ({{ primary.length
      }}<template v-if="others.length"> dari {{ sources.length }}</template
      >)
    </p>

    <ul class="space-y-2.5">
      <li
        v-for="source in visible"
        :id="`src-${messageId}-${source.number}`"
        :key="source.number"
        class="rounded-xl border bg-surface p-4 transition"
        :class="
          highlight === source.number
            ? 'border-primary ring-2 ring-primary/30'
            : 'border-line'
        "
      >
        <div class="flex items-start gap-3">
          <span
            class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-extrabold"
            :class="
              source.cited ? 'bg-primary text-white' : 'bg-soft text-muted'
            "
          >
            {{ source.number }}
          </span>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
              <p class="font-bold">{{ source.title }}</p>
              <span
                v-if="source.cited"
                class="rounded-full bg-primary-tint px-2 py-0.5 text-[11px] font-bold text-primary-dark"
              >
                Dirujuk
              </span>
            </div>
            <p class="mt-0.5 text-xs text-muted">{{ place(source) }}</p>

            <div
              class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]"
            >
              <button
                type="button"
                class="font-bold text-primary hover:underline"
                @click="expanded[source.number] = !expanded[source.number]"
              >
                {{
                  expanded[source.number]
                    ? "Sembunyikan kutipan"
                    : "Lihat kutipan"
                }}
              </button>
              <button
                v-if="source.has_file"
                type="button"
                class="font-bold text-primary hover:underline disabled:opacity-50"
                :disabled="downloading === source.number"
                @click="download(source)"
              >
                {{ downloading === source.number ? "Mengunduh..." : "Unduh" }}
              </button>
              <button
                v-else
                type="button"
                class="font-bold text-primary hover:underline"
                @click="emit('read', source)"
              >
                Baca
              </button>
              <span
                class="text-xs text-faint"
                title="Kemiripan kutipan dengan pertanyaan, skala 0 sampai 1"
              >
                kemiripan {{ score(source.score) }}
              </span>
            </div>

            <blockquote
              v-if="expanded[source.number]"
              class="mt-3 rounded-lg border-l-4 border-field bg-canvas px-4 py-3 text-[13px] leading-relaxed whitespace-pre-line text-muted"
            >
              {{ source.excerpt
              }}<template v-if="source.excerpt.length >= 280"> ...</template>
            </blockquote>
          </div>
        </div>
      </li>
    </ul>

    <button
      v-if="others.length"
      type="button"
      class="mt-3 text-[13px] font-bold text-primary hover:underline"
      @click="showOthers = !showOthers"
    >
      {{
        showOthers
          ? "Sembunyikan kutipan lain"
          : `Kutipan lain yang ikut dipertimbangkan (${others.length})`
      }}
    </button>
  </div>
</template>
