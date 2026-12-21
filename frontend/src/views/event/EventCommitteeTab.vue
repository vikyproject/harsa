<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { committeeApi } from "@/api/committee";
import { useEventContext } from "@/composables/useEventContext";
import { useAuthStore } from "@/stores/auth";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import { POSITION_LABELS } from "@/utils/format";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import MemberFormModal from "@/components/committee/MemberFormModal.vue";

const PER_PAGE = 10;

const { event, canManage, reload } = useEventContext();
const auth = useAuthStore();
const toast = useToastStore();

const members = ref([]);
const meta = ref({});
const divisions = ref([]);
const loading = ref(true);
const loadError = ref("");
const page = ref(1);
const filters = reactive({ q: "", division: "" });

const formOpen = ref(false);
const editing = ref(null);
const removeOpen = ref(false);
const removeTarget = ref(null);
const removing = ref(false);

const divisionOptions = computed(() => [
  { value: "", label: "Semua divisi" },
  ...divisions.value.map((division) => ({ value: division, label: division })),
]);

let requestId = 0;

async function load() {
  const current = ++requestId;
  loading.value = true;
  loadError.value = "";
  try {
    const result = await committeeApi.list(event.value.event_id, {
      q: filters.q || undefined,
      division: filters.division || undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== requestId) return;
    members.value = result.data;
    meta.value = result.meta;
    divisions.value = result.divisions;

    // Halaman terakhir kosong setelah ada anggota dikeluarkan: mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value -= 1;
      return load();
    }
    // Divisi yang dipilih sudah tidak ada lagi: kembali ke "Semua divisi"
    if (filters.division && !result.divisions.includes(filters.division))
      filters.division = "";
  } catch (error) {
    if (current === requestId) loadError.value = apiError(error);
  } finally {
    if (current === requestId) loading.value = false;
  }
}

let timer;
watch(
  () => filters.q,
  () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      page.value = 1;
      load();
    }, 300);
  },
);
watch(
  () => filters.division,
  () => {
    page.value = 1;
    load();
  },
);

function goTo(target) {
  page.value = target;
  load();
}

// Ketua hanya bisa diubah atau dikeluarkan oleh Admin
function canEditRow(member) {
  return canManage.value && (member.position !== "ketua" || auth.isAdmin);
}

function openAdd() {
  editing.value = null;
  formOpen.value = true;
}

function openEdit(member) {
  editing.value = member;
  formOpen.value = true;
}

function askRemove(member) {
  removeTarget.value = member;
  removeOpen.value = true;
}

async function refreshAfterChange(message) {
  toast.success(message);
  await Promise.all([load(), reload()]);
  auth.fetchMe().catch(() => {}); // jabatan pengguna ini mungkin ikut berubah
}

async function confirmRemove() {
  removing.value = true;
  try {
    await committeeApi.remove(
      event.value.event_id,
      removeTarget.value.committee_member_id,
    );
    removeOpen.value = false;
    await refreshAfterChange(
      `${removeTarget.value.user?.name} dikeluarkan dari panitia.`,
    );
  } catch (error) {
    removeOpen.value = false;
    toast.error(apiError(error));
  } finally {
    removing.value = false;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-3">
      <div class="relative w-full sm:w-80">
        <svg
          class="absolute top-1/2 left-3.5 -translate-y-1/2 text-faint"
          width="18"
          height="18"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
        >
          <circle cx="11" cy="11" r="6.5" />
          <path d="M16 16l4.5 4.5" />
        </svg>
        <input
          v-model="filters.q"
          type="search"
          placeholder="Cari nama panitia"
          class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>
      <BaseSelect
        v-model="filters.division"
        :options="divisionOptions"
        size="sm"
        class="w-48"
      />
      <BaseButton
        v-if="canManage"
        class="ml-auto"
        variant="primary"
        @click="openAdd"
        >Tambah anggota</BaseButton
      >
    </div>

    <BaseCard :padded="false" class="mt-5">
      <p v-if="loadError" class="px-6 py-10 text-center text-sm text-danger">
        {{ loadError }}
        <button type="button" class="ml-1 font-bold underline" @click="load">
          Coba lagi
        </button>
      </p>

      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-180 text-left text-sm">
          <thead>
            <tr class="border-b border-line text-xs text-muted">
              <th class="px-6 py-4 font-medium">Nama</th>
              <th class="px-4 py-4 font-medium">Divisi</th>
              <th class="px-4 py-4 font-medium">Jabatan</th>
              <th v-if="canManage" class="px-6 py-4 text-right font-medium">
                Aksi
              </th>
            </tr>
          </thead>
          <tbody :class="loading ? 'opacity-60' : ''">
            <tr
              v-for="member in members"
              :key="member.committee_member_id"
              class="border-b border-line last:border-0"
            >
              <td class="px-6 py-3.5">
                <div class="flex items-center gap-3">
                  <BaseAvatar :name="member.user?.name" :size="36" />
                  <div class="min-w-0">
                    <p class="truncate font-bold">
                      {{ member.user?.name }}
                      <span
                        v-if="member.user_id === auth.user?.user_id"
                        class="font-medium text-muted"
                        >(kamu)</span
                      >
                    </p>
                    <p class="truncate text-xs text-muted">
                      {{ member.user?.email }}
                    </p>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3.5">{{ member.division || "-" }}</td>
              <td class="px-4 py-3.5">
                <BasePill
                  :tone="member.position === 'anggota' ? 'soft' : 'primary'"
                >
                  {{ POSITION_LABELS[member.position] }}
                </BasePill>
              </td>
              <td
                v-if="canManage"
                class="px-6 py-3.5 text-right whitespace-nowrap"
              >
                <template v-if="canEditRow(member)">
                  <button
                    type="button"
                    class="mr-5 font-bold text-primary hover:underline"
                    @click="openEdit(member)"
                  >
                    Ubah
                  </button>
                  <button
                    type="button"
                    class="font-bold text-danger hover:underline"
                    @click="askRemove(member)"
                  >
                    Keluarkan
                  </button>
                </template>
                <span v-else class="text-xs text-faint">Hanya Admin</span>
              </td>
            </tr>
          </tbody>
        </table>

        <p
          v-if="loading && !members.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          Memuat...
        </p>
        <p
          v-else-if="!loading && !members.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          {{
            filters.q || filters.division
              ? "Tidak ada panitia yang cocok dengan pencarian ini."
              : "Belum ada panitia."
          }}
        </p>
      </div>

      <div
        v-if="meta.total"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
      >
        <p class="text-[13px] text-muted">
          Menampilkan {{ meta.from }}-{{ meta.to }} dari
          {{ meta.total }} anggota
        </p>
        <div class="flex gap-2">
          <BaseButton
            size="sm"
            :disabled="page <= 1 || loading"
            @click="goTo(page - 1)"
            >Sebelumnya</BaseButton
          >
          <BaseButton
            size="sm"
            :disabled="page >= meta.last_page || loading"
            @click="goTo(page + 1)"
          >
            Berikutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <p class="mt-4 text-xs text-muted">
      Divisi hanya label; hak akses mengikuti jabatan. Menunjuk atau mengubah
      ketua hanya dapat dilakukan Admin.
    </p>

    <MemberFormModal
      v-model="formOpen"
      :event="event"
      :member="editing"
      :divisions="divisions"
      :is-admin="auth.isAdmin"
      @saved="refreshAfterChange"
    />

    <BaseModal
      v-model="removeOpen"
      title="Keluarkan anggota?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ removeTarget?.user?.name }}</strong> tidak
        lagi menjadi panitia event ini dan tidak bisa membukanya. Kamu bisa
        menambahkannya kembali kapan saja.
      </p>
      <template #footer>
        <BaseButton @click="removeOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="removing" @click="confirmRemove"
          >Keluarkan</BaseButton
        >
      </template>
    </BaseModal>
  </div>
</template>
