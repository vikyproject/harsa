<script setup>
import { computed, provide, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { eventsApi } from "@/api/events";
import { EVENT_KEY } from "@/composables/useEventContext";
import { useAuthStore } from "@/stores/auth";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import { formatDateRange } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import EditEventModal from "@/components/events/EditEventModal.vue";
import EventStatusMenu from "@/components/events/EventStatusMenu.vue";
import EventTabs from "@/components/events/EventTabs.vue";

const props = defineProps({ id: { type: String, required: true } });

const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();

const event = ref(null);
const loading = ref(true);
const errorStatus = ref(0);
const errorMessage = ref("");
const editOpen = ref(false);

let requestId = 0;

async function load() {
  const current = ++requestId;
  loading.value = true;
  errorStatus.value = 0;
  errorMessage.value = "";
  try {
    const result = await eventsApi.get(props.id);
    if (current === requestId) event.value = result;
  } catch (error) {
    if (current !== requestId) return;
    event.value = null;
    errorStatus.value = error.response?.status ?? 0;
    errorMessage.value = apiError(error);
  } finally {
    if (current === requestId) loading.value = false;
  }
}

watch(() => props.id, load, { immediate: true });

const canManage = computed(
  () =>
    auth.isAdmin || ["ketua", "koordinator"].includes(event.value?.my_position),
);

function setEvent(value) {
  event.value = value;
}

provide(EVENT_KEY, { event, canManage, reload: load, setEvent });

function onSaved(updated) {
  event.value = updated;
  toast.success("Event diperbarui.");
}

function onDeleted() {
  toast.success("Event dihapus.");
  router.push({ name: "events" });
}
</script>

<template>
  <div>
    <p v-if="loading && !event" class="mt-16 text-center text-sm text-muted">
      Memuat...
    </p>

    <div v-else-if="!event" class="mx-auto mt-16 max-w-md text-center">
      <p class="text-lg font-extrabold">
        {{
          errorStatus === 403
            ? "Kamu bukan panitia event ini"
            : errorStatus === 404
              ? "Event tidak ditemukan"
              : "Event tidak dapat dibuka"
        }}
      </p>
      <p class="mt-2 text-sm text-muted">
        {{
          errorStatus === 403
            ? "Hanya panitia event dan Admin yang dapat membukanya. Hubungi ketua event kalau kamu seharusnya ikut."
            : errorStatus === 404
              ? "Alamatnya mungkin salah, atau event ini sudah dihapus."
              : errorMessage
        }}
      </p>
      <div class="mt-6 flex justify-center gap-3">
        <BaseButton variant="primary" @click="router.push({ name: 'events' })"
          >Kembali ke daftar event</BaseButton
        >
        <BaseButton
          v-if="errorStatus !== 403 && errorStatus !== 404"
          @click="load"
          >Coba lagi</BaseButton
        >
      </div>
    </div>

    <template v-else>
      <nav
        class="text-[13px] font-medium text-muted"
        aria-label="Posisi halaman"
      >
        <RouterLink :to="{ name: 'events' }" class="hover:underline"
          >Events</RouterLink
        >
        <span class="mx-1.5">/</span>
        <span>{{ event.name }}</span>
      </nav>

      <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
          <h1 class="text-[28px] leading-tight font-extrabold">
            {{ event.name }}
          </h1>
          <p class="mt-2 text-sm text-muted">
            {{ formatDateRange(event.start_date, event.end_date) }}
            <template v-if="event.location">
              &nbsp;|&nbsp; {{ event.location }}</template
            >
          </p>
        </div>
        <div class="flex flex-col items-end gap-3">
          <EventStatusMenu
            :event="event"
            :can-manage="canManage"
            @changed="setEvent"
          />
          <BaseButton v-if="canManage" @click="editOpen = true"
            >Ubah event</BaseButton
          >
        </div>
      </div>

      <div class="mt-8">
        <EventTabs :id="event.event_id" />
      </div>

      <div class="mt-6">
        <RouterView />
      </div>

      <EditEventModal
        v-model="editOpen"
        :event="event"
        :can-delete="auth.isAdmin"
        @saved="onSaved"
        @deleted="onDeleted"
      />
    </template>
  </div>
</template>
