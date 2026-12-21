<script setup>
import { onMounted, reactive, ref, watch } from "vue";
import { usersApi } from "@/api/users";
import { useAuthStore } from "@/stores/auth";
import { useToastStore } from "@/stores/toast";
import { apiError } from "@/utils/errors";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import BaseToggle from "@/components/ui/BaseToggle.vue";
import ResetPasswordModal from "@/components/users/ResetPasswordModal.vue";
import UserFormModal from "@/components/users/UserFormModal.vue";

const PER_PAGE = 10;

const auth = useAuthStore();
const toast = useToastStore();

const users = ref([]);
const meta = ref({});
const loading = ref(false);
const loadError = ref("");
const page = ref(1);
const filters = reactive({ q: "", role: "", status: "" });

const roleOptions = [
  { value: "", label: "Semua peran" },
  { value: "admin", label: "Admin" },
  { value: "anggota", label: "Anggota" },
];
const statusOptions = [
  { value: "", label: "Semua status" },
  { value: "aktif", label: "Aktif" },
  { value: "nonaktif", label: "Nonaktif" },
];

// Dialog
const formOpen = ref(false);
const editing = ref(null);
const resetOpen = ref(false);
const resetTarget = ref(null);
const confirmOpen = ref(false);
const confirmTarget = ref(null);
const confirmLoading = ref(false);

let requestId = 0;

async function load() {
  const current = ++requestId;
  loading.value = true;
  loadError.value = "";
  try {
    const result = await usersApi.list({
      q: filters.q || undefined,
      role: filters.role || undefined,
      status: filters.status || undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== requestId) return;
    users.value = result.data;
    meta.value = result.meta;

    // Halaman terakhir menjadi kosong (misalnya setelah filter berubah): mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value -= 1;
      return load();
    }
  } catch (error) {
    if (current === requestId) loadError.value = apiError(error);
  } finally {
    if (current === requestId) loading.value = false;
  }
}

// Pencarian dan filter: tunggu 300 ms setelah pengguna berhenti mengetik
let timer;
watch(
  () => [filters.q, filters.role, filters.status],
  () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      page.value = 1;
      load();
    }, 300);
  },
);

function goTo(target) {
  page.value = target;
  load();
}

function openCreate() {
  editing.value = null;
  formOpen.value = true;
}

function openEdit(user) {
  editing.value = user;
  formOpen.value = true;
}

function openReset(user) {
  resetTarget.value = user;
  resetOpen.value = true;
}

function onSaved(message) {
  toast.success(message);
  load();
}

async function requestStatus(user, active) {
  if (!active) {
    confirmTarget.value = user;
    confirmOpen.value = true;
    return;
  }
  await changeStatus(user, true);
}

async function changeStatus(user, active) {
  try {
    await usersApi.setStatus(user.user_id, active);
    toast.success(
      active ? `${user.name} diaktifkan.` : `${user.name} dinonaktifkan.`,
    );
  } catch (error) {
    toast.error(apiError(error));
  }
  await load();
}

async function confirmDeactivate() {
  confirmLoading.value = true;
  await changeStatus(confirmTarget.value, false);
  confirmLoading.value = false;
  confirmOpen.value = false;
}

onMounted(load);
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-[28px] leading-tight font-extrabold">Users</h1>
        <p class="mt-1 text-sm text-muted">Kelola akun dan status pengguna</p>
      </div>
      <BaseButton variant="primary" @click="openCreate">
        Tambah akun
      </BaseButton>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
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
          placeholder="Cari nama atau email"
          class="h-10 w-full rounded-[10px] border border-field bg-surface pr-3 pl-10 text-sm placeholder:text-faint focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>
      <BaseSelect
        v-model="filters.role"
        :options="roleOptions"
        size="sm"
        class="w-44"
      />
      <BaseSelect
        v-model="filters.status"
        :options="statusOptions"
        size="sm"
        class="w-44"
      />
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
            <tr class="border-b border-line text-xs font-medium text-muted">
              <th class="px-6 py-4 font-medium">Nama</th>
              <th class="px-4 py-4 font-medium">Peran akun</th>
              <th class="px-4 py-4 font-medium">Event diikuti</th>
              <th class="px-4 py-4 font-medium">Status</th>
              <th class="px-6 py-4 text-right font-medium">Aksi</th>
            </tr>
          </thead>
          <tbody :class="loading ? 'opacity-60' : ''">
            <tr
              v-for="user in users"
              :key="user.user_id"
              class="border-b border-line last:border-0"
            >
              <td class="px-6 py-3.5">
                <div class="flex items-center gap-3">
                  <BaseAvatar
                    :name="user.name"
                    :size="36"
                    :muted="!user.is_active"
                  />
                  <div class="min-w-0">
                    <p
                      class="truncate font-bold"
                      :class="user.is_active ? '' : 'text-faint'"
                    >
                      {{ user.name }}
                      <span
                        v-if="user.user_id === auth.user?.user_id"
                        class="font-medium text-muted"
                        >(kamu)</span
                      >
                    </p>
                    <p class="truncate text-xs text-muted">{{ user.email }}</p>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3.5">
                <BasePill :tone="user.role === 'admin' ? 'primary' : 'soft'">
                  {{ user.role === "admin" ? "Admin" : "Anggota" }}
                </BasePill>
              </td>
              <td class="px-4 py-3.5">{{ user.events_count ?? 0 }} event</td>
              <td class="px-4 py-3.5">
                <div class="flex items-center gap-3">
                  <BaseToggle
                    :model-value="user.is_active"
                    :disabled="user.user_id === auth.user?.user_id"
                    @update:model-value="requestStatus(user, $event)"
                  />
                  <span :class="user.is_active ? '' : 'text-faint'">
                    {{ user.is_active ? "Aktif" : "Nonaktif" }}
                  </span>
                </div>
              </td>
              <td class="px-6 py-3.5 text-right whitespace-nowrap">
                <button
                  type="button"
                  class="mr-5 font-bold text-primary hover:underline"
                  @click="openEdit(user)"
                >
                  Ubah
                </button>
                <button
                  type="button"
                  class="font-bold text-primary hover:underline"
                  @click="openReset(user)"
                >
                  Atur ulang sandi
                </button>
              </td>
            </tr>
          </tbody>
        </table>

        <p
          v-if="!loading && !users.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          Tidak ada pengguna yang cocok dengan pencarian ini.
        </p>
        <p
          v-if="loading && !users.length"
          class="px-6 py-12 text-center text-sm text-muted"
        >
          Memuat...
        </p>
      </div>

      <div
        v-if="meta.total"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
      >
        <p class="text-[13px] text-muted">
          Menampilkan {{ meta.from }}-{{ meta.to }} dari
          {{ meta.total }} pengguna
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

    <UserFormModal
      v-model="formOpen"
      :user="editing"
      :self-id="auth.user?.user_id"
      @saved="onSaved"
    />
    <ResetPasswordModal
      v-model="resetOpen"
      :user="resetTarget"
      @saved="onSaved"
    />

    <BaseModal
      v-model="confirmOpen"
      title="Nonaktifkan akun?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        <strong class="text-ink">{{ confirmTarget?.name }}</strong> tidak akan
        bisa masuk lagi dan sesi yang sedang aktif langsung berakhir. Akun bisa
        diaktifkan kembali kapan saja.
      </p>
      <template #footer>
        <BaseButton @click="confirmOpen = false">Batal</BaseButton>
        <BaseButton
          variant="danger"
          :loading="confirmLoading"
          @click="confirmDeactivate"
        >
          Nonaktifkan
        </BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
