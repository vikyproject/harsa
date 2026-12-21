<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import BaseButton from "@/components/ui/BaseButton.vue";

const props = defineProps({
  open: Boolean,
  secondsLeft: { type: Number, default: 0 },
});

const emit = defineEmits(["stay", "logout"]);
const stayButton = ref(null);

const countdown = computed(() => {
  const total = Math.max(0, Math.ceil(props.secondsLeft));
  const minutes = Math.floor(total / 60);
  const seconds = total % 60;
  return `${minutes}:${String(seconds).padStart(2, "0")}`;
});

watch(
  () => props.open,
  async (open) => {
    if (!open) return;
    await nextTick();
    stayButton.value?.$el?.focus?.();
  },
);

function onKeydown(event) {
  if (props.open && event.key === "Escape") {
    event.preventDefault();
    event.stopImmediatePropagation();
    emit("stay");
  }
}

onMounted(() => window.addEventListener("keydown", onKeydown));
onBeforeUnmount(() => window.removeEventListener("keydown", onKeydown));
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-[60] flex items-center justify-center bg-sidebar/55 p-4"
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="idle-warning-title"
      aria-describedby="idle-warning-desc"
      data-idle-warning
      @click.self="emit('stay')"
    >
      <div class="w-full max-w-[480px] rounded-[20px] border border-line bg-surface p-8">
        <div class="flex items-start gap-4">
          <span
            class="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary-tint text-primary"
            aria-hidden="true"
          >
            <svg
              width="24"
              height="24"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.8"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" />
            </svg>
          </span>

          <div>
            <h2 id="idle-warning-title" class="text-xl font-extrabold">
              Sesi hampir berakhir
            </h2>
            <p
              id="idle-warning-desc"
              class="mt-2 text-[14px] leading-relaxed text-muted"
            >
              Tidak ada aktivitas terdeteksi. Kamu akan keluar otomatis dalam
              <span class="font-bold text-ink tabular-nums">{{ countdown }}</span
              >.
            </p>
          </div>
        </div>

        <div
          class="mt-7 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end"
        >
          <BaseButton variant="secondary" @click="emit('logout')">
            Keluar sekarang
          </BaseButton>
          <BaseButton ref="stayButton" variant="primary" @click="emit('stay')">
            Tetap masuk
          </BaseButton>
        </div>
      </div>
    </div>
  </Teleport>
</template>
