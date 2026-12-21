<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { eventsApi } from "@/api/events";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import { STATUS_META } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const props = defineProps({
  event: { type: Object, required: true },
  canManage: Boolean,
});
const emit = defineEmits(["changed"]);

const toast = useToastStore();

const open = ref(false);
const root = ref(null);
const saving = ref(false);
const confirmOpen = ref(false);

const pillClass = {
  soft: "bg-soft text-muted",
  gold: "bg-gold-tint text-gold-ink",
  primary: "bg-primary-tint text-primary-dark",
  danger: "bg-danger-tint text-danger",
};
const dotClass = {
  soft: "bg-faint",
  gold: "bg-gold",
  primary: "bg-primary",
  danger: "bg-danger",
};

const current = computed(
  () => STATUS_META[props.event.status] ?? STATUS_META.draft,
);
const options = Object.entries(STATUS_META).map(([value, meta]) => ({
  value,
  ...meta,
}));

function closeOnOutsideClick(e) {
  if (root.value && !root.value.contains(e.target)) open.value = false;
}
onMounted(() => document.addEventListener("mousedown", closeOnOutsideClick));
onUnmounted(() =>
  document.removeEventListener("mousedown", closeOnOutsideClick),
);

function choose(status) {
  open.value = false;
  if (status === props.event.status) return;
  if (status === "dibatalkan") confirmOpen.value = true;
  else apply(status);
}

async function apply(status) {
  saving.value = true;
  try {
    const updated = await eventsApi.setStatus(props.event.event_id, status);
    emit("changed", updated);
    toast.success(`Status diubah menjadi ${STATUS_META[status].label}.`);
  } catch (error) {
    toast.error(apiError(error));
  } finally {
    saving.value = false;
    confirmOpen.value = false;
  }
}
</script>

<template>
  <span
    v-if="!canManage"
    class="inline-flex h-8 items-center rounded-full px-4 text-[13px] font-bold"
    :class="pillClass[current.tone]"
  >
    {{ current.label }}
  </span>

  <div v-else ref="root" class="relative">
    <button
      type="button"
      class="inline-flex h-8 items-center gap-2 rounded-full px-4 text-[13px] font-bold transition hover:opacity-80 disabled:opacity-60"
      :class="pillClass[current.tone]"
      :disabled="saving"
      aria-haspopup="menu"
      :aria-expanded="open"
      @click="open = !open"
    >
      {{ current.label }}
      <svg
        width="12"
        height="12"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="3"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M6 9l6 6 6-6" />
      </svg>
    </button>

    <div
      v-if="open"
      class="absolute right-0 z-20 mt-2 w-48 rounded-xl border border-line bg-surface p-1.5 shadow-sm"
      role="menu"
    >
      <p class="px-3 py-2 text-xs text-muted">Ubah status</p>
      <button
        v-for="option in options"
        :key="option.value"
        type="button"
        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-canvas"
        :class="option.value === event.status ? 'font-bold' : 'font-medium'"
        role="menuitem"
        @click="choose(option.value)"
      >
        <span class="size-2 rounded-full" :class="dotClass[option.tone]" />
        {{ option.label }}
        <span v-if="option.value === event.status" class="ml-auto text-primary"
          >&#10003;</span
        >
      </button>
    </div>

    <BaseModal
      v-model="confirmOpen"
      title="Batalkan event?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        Status <strong class="text-ink">{{ event.name }}</strong> akan menjadi
        Dibatalkan. Event tetap tersimpan, dan statusnya bisa diubah kembali
        kapan saja.
      </p>
      <template #footer>
        <BaseButton @click="confirmOpen = false">Kembali</BaseButton>
        <BaseButton
          variant="danger"
          :loading="saving"
          @click="apply('dibatalkan')"
          >Batalkan event</BaseButton
        >
      </template>
    </BaseModal>
  </div>
</template>
