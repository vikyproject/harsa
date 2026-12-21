<script setup>
import { onMounted, ref, watch } from "vue";
import { committeeApi } from "@/api/committee";
import { useEventContext } from "@/composables/useEventContext";
import { apiError } from "@/utils/errors";
import { POSITION_LABELS, formatDateRange } from "@/utils/format";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseCard from "@/components/ui/BaseCard.vue";

const { event } = useEventContext();

const members = ref([]);
const loading = ref(true);
const error = ref("");

async function load() {
  loading.value = true;
  error.value = "";
  try {
    const result = await committeeApi.list(event.value.event_id, {
      per_page: 5,
    });
    members.value = result.data;
  } catch (e) {
    error.value = apiError(e);
  } finally {
    loading.value = false;
  }
}

onMounted(load);
watch(() => event.value?.event_id, load);
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
    <BaseCard>
      <h2 class="text-base font-extrabold">Deskripsi</h2>
      <p
        v-if="event.description"
        class="mt-3 text-[15px] leading-relaxed whitespace-pre-line text-muted"
      >
        {{ event.description }}
      </p>
      <p v-else class="mt-3 text-sm text-faint">
        Belum ada deskripsi. Tambahkan lewat tombol Ubah event.
      </p>

      <dl class="mt-6 grid gap-5 border-t border-line pt-5 sm:grid-cols-3">
        <div>
          <dt class="text-xs font-medium text-muted">Tanggal</dt>
          <dd class="mt-1 text-base font-bold">
            {{ formatDateRange(event.start_date, event.end_date) }}
          </dd>
        </div>
        <div>
          <dt class="text-xs font-medium text-muted">Lokasi</dt>
          <dd class="mt-1 text-base font-bold">{{ event.location || "-" }}</dd>
        </div>
        <div>
          <dt class="text-xs font-medium text-muted">Ketua</dt>
          <dd class="mt-1 text-base font-bold">
            {{ event.ketua?.name || "Belum ada" }}
          </dd>
        </div>
      </dl>
    </BaseCard>

    <BaseCard>
      <div class="flex items-center justify-between">
        <h2 class="text-base font-extrabold">Panitia inti</h2>
        <RouterLink
          :to="{ name: 'event-panitia', params: { id: event.event_id } }"
          class="text-[13px] font-bold text-primary hover:underline"
        >
          Semua {{ event.committee_count }}
        </RouterLink>
      </div>

      <p v-if="error" class="mt-4 text-sm text-danger">{{ error }}</p>
      <p v-else-if="loading" class="mt-4 text-sm text-muted">Memuat...</p>
      <p v-else-if="!members.length" class="mt-4 text-sm text-muted">
        Belum ada panitia.
      </p>
      <ul v-else class="mt-4 space-y-4">
        <li
          v-for="member in members"
          :key="member.committee_member_id"
          class="flex items-center gap-3"
        >
          <BaseAvatar :name="member.user?.name" :size="32" />
          <div class="min-w-0 leading-tight">
            <p class="truncate text-sm font-bold">{{ member.user?.name }}</p>
            <p class="text-xs text-muted">
              {{ POSITION_LABELS[member.position]
              }}<template v-if="member.division">
                &middot; {{ member.division }}</template
              >
            </p>
          </div>
        </li>
      </ul>
    </BaseCard>

    <p
      class="rounded-2xl border border-dashed border-field px-6 py-5 text-[13px] text-muted lg:col-span-2"
    >
      Ringkasan sponsor, anggaran, turnamen, dan risiko muncul di sini setelah
      modulnya dibuat.
    </p>
  </div>
</template>
