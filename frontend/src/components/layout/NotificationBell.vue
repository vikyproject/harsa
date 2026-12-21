<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { notificationsApi } from "@/api/notifications";
import { useAutoRefresh } from "@/composables/useAutoRefresh";
import { useAuthStore } from "@/stores/auth";
import { apiError } from "@/utils/errors";

const auth = useAuthStore();
const router = useRouter();

const root = ref(null);
const open = ref(false);
const items = ref([]);
const loaded = ref(false);
const error = ref("");
const seen = ref({}); // key -> signature yang sudah dilihat

const storageKey = computed(
  () => `harsa_alerts_seen_${auth.user?.user_id ?? "anon"}`,
);

function readSeen() {
  try {
    seen.value =
      JSON.parse(localStorage.getItem(storageKey.value) ?? "{}") ?? {};
  } catch {
    seen.value = {};
  }
}

function saveSeen() {
  try {
    localStorage.setItem(storageKey.value, JSON.stringify(seen.value));
  } catch {
    // tanpa penyimpanan, semua item dianggap baru di kunjungan berikutnya
  }
}

// Item baru bila belum pernah dilihat, atau isinya sudah berubah sejak dilihat
const isNew = (item) => seen.value[item.key] !== item.signature;
const unseenCount = computed(() => items.value.filter(isNew).length);
const badge = computed(() =>
  unseenCount.value > 9 ? "9+" : String(unseenCount.value),
);

const DOT = { danger: "bg-danger", warn: "bg-warn", info: "bg-primary" };

async function load() {
  try {
    const data = await notificationsApi.list();
    items.value = data.items;
    error.value = "";
    loaded.value = true;

    // Catatan untuk item yang sudah tidak ada dibuang agar penyimpanan tidak menumpuk
    const keys = new Set(data.items.map((item) => item.key));
    const kept = Object.fromEntries(
      Object.entries(seen.value).filter(([key]) => keys.has(key)),
    );
    if (Object.keys(kept).length !== Object.keys(seen.value).length) {
      seen.value = kept;
      saveSeen();
    }
  } catch (e) {
    // Penyegaran otomatis yang gagal tidak mengganggu; pesan hanya tampil bila belum pernah berhasil
    if (!loaded.value)
      error.value = apiError(e, "Notifikasi tidak dapat dimuat.");
  }
}

useAutoRefresh(load, () => 60000);

function toggle() {
  open.value = !open.value;
  if (open.value) load();
}

function markSeen(item) {
  seen.value = { ...seen.value, [item.key]: item.signature };
  saveSeen();
}

function markAllSeen() {
  seen.value = {
    ...seen.value,
    ...Object.fromEntries(
      items.value.map((item) => [item.key, item.signature]),
    ),
  };
  saveSeen();
}

function go(item) {
  markSeen(item);
  open.value = false;

  const query = { ...item.link.query };
  if (item.link.name === "dokumen") query.t = Date.now(); // agar halaman Dokumen membaca ulang filternya

  router.push({ name: item.link.name, params: { ...item.link.params }, query });
}

function onOutside(event) {
  if (root.value && !root.value.contains(event.target)) open.value = false;
}

function onKey(event) {
  if (event.key === "Escape") open.value = false;
}

watch(storageKey, readSeen);

onMounted(() => {
  readSeen();
  load();
  document.addEventListener("mousedown", onOutside);
  document.addEventListener("keydown", onKey);
});

onBeforeUnmount(() => {
  document.removeEventListener("mousedown", onOutside);
  document.removeEventListener("keydown", onKey);
});
</script>

<template>
  <div ref="root" class="relative">
    <button
      type="button"
      class="relative flex size-10 items-center justify-center rounded-[10px] text-muted transition hover:bg-canvas"
      :aria-label="
        unseenCount > 0 ? `Notifikasi, ${unseenCount} baru` : 'Notifikasi'
      "
      aria-haspopup="true"
      :aria-expanded="open"
      @click="toggle"
    >
      <svg
        width="22"
        height="22"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
      >
        <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" />
        <path d="M10 20a2 2 0 0 0 4 0" />
      </svg>
      <span
        v-if="unseenCount > 0"
        class="absolute -top-0.5 -right-0.5 flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-extrabold text-white ring-2 ring-surface"
        aria-hidden="true"
      >
        {{ badge }}
      </span>
    </button>

    <div
      v-if="open"
      role="dialog"
      aria-label="Notifikasi"
      class="fixed inset-x-3 top-19 z-40 max-h-[75vh] overflow-y-auto rounded-xl border border-line bg-surface shadow-sm sm:absolute sm:inset-x-auto sm:top-full sm:right-0 sm:mt-2 sm:w-100"
    >
      <div
        class="flex items-center justify-between gap-3 border-b border-line px-4 py-3"
      >
        <p class="text-sm font-extrabold">Perlu perhatian</p>
        <button
          v-if="unseenCount > 0"
          type="button"
          class="text-xs font-bold text-primary hover:underline"
          @click="markAllSeen"
        >
          Tandai semua dilihat
        </button>
      </div>

      <p
        v-if="error"
        class="px-4 py-6 text-center text-sm text-danger"
        role="alert"
      >
        {{ error }}
      </p>
      <p v-else-if="!loaded" class="px-4 py-6 text-center text-sm text-muted">
        Memuat...
      </p>
      <p
        v-else-if="!items.length"
        class="px-4 py-8 text-center text-sm text-muted"
      >
        Tidak ada yang perlu diperhatikan sekarang.
      </p>

      <ul v-else class="p-2">
        <li v-for="item in items" :key="item.key">
          <button
            type="button"
            class="flex w-full items-start gap-3 rounded-lg px-3 py-3 text-left transition hover:bg-canvas"
            @click="go(item)"
          >
            <span
              class="mt-1.5 size-2.5 shrink-0 rounded-full"
              :class="DOT[item.severity]"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1">
              <span
                class="block text-sm leading-snug"
                :class="isNew(item) ? 'font-extrabold' : 'font-medium'"
                >{{ item.title }}</span
              >
              <span class="mt-0.5 block text-xs leading-snug text-muted">{{
                item.detail
              }}</span>
              <span
                v-if="item.event"
                class="mt-1 block truncate text-xs text-faint"
                >{{ item.event.name }}</span
              >
            </span>
            <span
              v-if="isNew(item)"
              class="mt-1 shrink-0 rounded-full bg-primary-tint px-2 py-0.5 text-[10px] font-extrabold text-primary-dark"
              >Baru</span
            >
          </button>
        </li>
      </ul>

      <p
        class="border-t border-line px-4 py-3 text-xs leading-relaxed text-muted"
      >
        Daftar ini dihitung dari data terbaru dan hilang sendiri setelah
        urusannya selesai. &ldquo;Baru&rdquo; muncul lagi bila isinya berubah.
      </p>
    </div>
  </div>
</template>
