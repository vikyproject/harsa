<script setup>
import { onMounted, onUnmounted } from "vue";

const open = defineModel({ type: Boolean, default: false });

defineProps({
  title: String,
  subtitle: String,
  width: { type: String, default: "max-w-[640px]" },
});

function onKey(event) {
  if (event.key === "Escape") open.value = false;
}

onMounted(() => window.addEventListener("keydown", onKey));
onUnmounted(() => window.removeEventListener("keydown", onKey));
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-sidebar/55 p-4"
      @mousedown.self="open = false"
    >
      <div
        class="max-h-full w-full overflow-y-auto rounded-[20px] border border-line bg-surface"
        :class="width"
        role="dialog"
        aria-modal="true"
      >
        <header
          class="flex items-start justify-between gap-4 border-b border-line px-8 py-6"
        >
          <div>
            <h2 class="text-xl font-extrabold">{{ title }}</h2>
            <p v-if="subtitle" class="mt-1 text-[13px] text-muted">
              {{ subtitle }}
            </p>
          </div>
          <button
            type="button"
            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-canvas text-lg leading-none text-muted hover:bg-soft"
            aria-label="Tutup"
            @click="open = false"
          >
            &times;
          </button>
        </header>
        <div class="px-8 py-6">
          <slot />
        </div>
        <footer
          v-if="$slots.footer"
          class="flex justify-end gap-3 border-t border-line px-8 py-5"
        >
          <slot name="footer" />
        </footer>
      </div>
    </div>
  </Teleport>
</template>
