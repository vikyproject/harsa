<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { sponsorshipsApi } from "@/api/sponsors";
import { useEventContext } from "@/composables/useEventContext";
import { apiError } from "@/utils/errors";
import { SPONSORSHIP_STATUS, formatRupiah } from "@/utils/format";
import { useToastStore } from "@/stores/toast";
import BaseButton from "@/components/ui/BaseButton.vue";
import SponsorshipFormModal from "@/components/sponsors/SponsorshipFormModal.vue";

const { event, canManage } = useEventContext();
const toast = useToastStore();

const items = ref([]);
const summary = ref({ total: 0, status_counts: {}, deal_total_value: "0.00" });
const loading = ref(true);
const loadError = ref("");

const formOpen = ref(false);
const editing = ref(null);

const columns = computed(() =>
  SPONSORSHIP_STATUS.map((status) => ({
    ...status,
    items: items.value.filter((item) => item.status === status.value),
  })),
);
const takenSponsorIds = computed(() =>
  items.value.map((item) => item.sponsor_id),
);

async function load() {
  loading.value = true;
  loadError.value = "";
  try {
    const result = await sponsorshipsApi.listByEvent(event.value.event_id);
    items.value = result.data;
    summary.value = result.summary;
  } catch (error) {
    loadError.value = apiError(error);
  } finally {
    loading.value = false;
  }
}

function openAdd() {
  editing.value = null;
  formOpen.value = true;
}

function openEdit(item) {
  if (!canManage.value) return;
  editing.value = item;
  formOpen.value = true;
}

function onSaved(message) {
  toast.success(message);
  load();
}

onMounted(load);
watch(() => event.value?.event_id, load);
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-extrabold">Kesepakatan sponsor</h2>
      <BaseButton v-if="canManage" variant="primary" @click="openAdd"
        >Tambah kesepakatan</BaseButton
      >
    </div>

    <p v-if="loadError" class="mt-8 text-center text-sm text-danger">
      {{ loadError }}
      <button type="button" class="ml-1 font-bold underline" @click="load">
        Coba lagi
      </button>
    </p>

    <p
      v-else-if="loading && !items.length"
      class="mt-12 text-center text-sm text-muted"
    >
      Memuat...
    </p>

    <div
      v-else
      class="mt-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-4"
      :class="loading ? 'opacity-60' : ''"
    >
      <section
        v-for="column in columns"
        :key="column.value"
        class="rounded-2xl bg-[#e8edea] p-4"
      >
        <header class="mb-4 flex items-center justify-between px-2 pt-1">
          <h3 class="text-[15px] font-extrabold">{{ column.label }}</h3>
          <span
            class="flex h-6.5 min-w-8.5 items-center justify-center rounded-full px-2 text-xs font-bold"
            :class="
              column.value === 'deal'
                ? 'bg-primary-tint text-primary-dark'
                : 'bg-surface text-muted'
            "
          >
            {{ column.items.length }}
          </span>
        </header>

        <p v-if="!column.items.length" class="px-2 pb-2 text-[13px] text-faint">
          Belum ada
        </p>

        <ul class="space-y-3">
          <li v-for="item in column.items" :key="item.sponsorship_id">
            <component
              :is="canManage ? 'button' : 'div'"
              :type="canManage ? 'button' : undefined"
              class="block w-full rounded-xl border border-line bg-surface p-4 text-left"
              :class="canManage ? 'transition hover:border-primary/50' : ''"
              @click="openEdit(item)"
            >
              <p class="text-[15px] font-bold">{{ item.sponsor?.name }}</p>
              <p class="mt-0.5 text-[13px] font-medium text-muted">
                {{ item.package_name }}
              </p>
              <p
                class="mt-3 text-[17px] font-extrabold"
                :class="item.status === 'deal' ? 'text-primary-dark' : ''"
              >
                {{ formatRupiah(item.value) }}
              </p>
              <p
                v-if="item.obligations"
                class="mt-1.5 line-clamp-2 text-xs text-muted"
              >
                {{ item.obligations }}
              </p>
            </component>
          </li>
        </ul>
      </section>
    </div>

    <p v-if="!loadError" class="mt-5 text-xs text-muted">
      Total sponsor deal
      <strong class="text-ink">{{
        formatRupiah(summary.deal_total_value)
      }}</strong
      >.
      <template v-if="canManage"
        >Klik kartu untuk mengubah atau menghapus kesepakatan.</template
      >
      <template v-else>
        Panitia hanya melihat kesepakatan; menambah dan mengubah hanya untuk
        Admin dan ketua atau koordinator.
      </template>
    </p>

    <SponsorshipFormModal
      v-model="formOpen"
      :event="event"
      :sponsorship="editing"
      :taken-sponsor-ids="takenSponsorIds"
      @saved="onSaved"
    />
  </div>
</template>
