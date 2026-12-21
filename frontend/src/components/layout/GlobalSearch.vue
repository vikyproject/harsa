<script setup>
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  ref,
  watch,
} from "vue";
import { useRouter } from "vue-router";
import { searchApi } from "@/api/search";
import { apiError } from "@/utils/errors";
import { POSITION_LABELS, STATUS_META, formatDate } from "@/utils/format";

const router = useRouter();

const root = ref(null);
const input = ref(null);
const query = ref("");
const open = ref(false);
const mobileOpen = ref(false);
const loading = ref(false);
const error = ref("");
const results = ref(null);
const active = ref(-1);

const MIN = 2;
let timer = null;
let requestId = 0;

const term = computed(() => query.value.trim());
const ready = computed(() => term.value.length >= MIN);

// Potong teks menjadi bagian biasa dan bagian yang cocok dengan kata kunci
function parts(text) {
  const value = String(text ?? "");
  const needle = term.value;
  const index = needle ? value.toLowerCase().indexOf(needle.toLowerCase()) : -1;

  if (index < 0) return [{ text: value, match: false }];

  return [
    { text: value.slice(0, index), match: false },
    { text: value.slice(index, index + needle.length), match: true },
    { text: value.slice(index + needle.length), match: false },
  ].filter((piece) => piece.text);
}

// Hasil dikelompokkan; tiap baris punya nomor urut untuk navigasi keyboard
const groups = computed(() => {
  const data = results.value;
  if (!data) return [];

  let index = 0;
  const next = (row) => ({ ...row, index: index++ });
  const list = [];

  if (data.events.items.length) {
    list.push({
      key: "events",
      title: "Event",
      more: data.events.total - data.events.items.length,
      rows: data.events.items.map((event) =>
        next({
          id: `event-${event.event_id}`,
          kind: "event",
          title: event.name,
          subtitle: [
            STATUS_META[event.status]?.label,
            formatDate(event.start_date),
            event.location,
          ]
            .filter(Boolean)
            .join(" \u00b7 "),
          to: { name: "event-detail", params: { id: event.event_id } },
        }),
      ),
    });
  }

  if (data.documents.items.length) {
    const rows = data.documents.items.map((doc) =>
      next({
        id: `doc-${doc.document_id}`,
        kind: "document",
        title: doc.title,
        subtitle: [doc.category, doc.event?.name ?? "Dokumen organisasi"].join(
          " \u00b7 ",
        ),
        to: { name: "dokumen", query: { q: doc.title } },
      }),
    );
    if (data.documents.total > data.documents.items.length) {
      rows.push(
        next({
          id: "doc-all",
          kind: "document",
          all: true,
          title: `Lihat semua ${data.documents.total} dokumen`,
          subtitle: "",
          to: { name: "dokumen", query: { q: term.value } },
        }),
      );
    }
    list.push({ key: "documents", title: "Dokumen", more: 0, rows });
  }

  if (data.committee.items.length) {
    list.push({
      key: "committee",
      title: "Panitia",
      more: data.committee.total - data.committee.items.length,
      rows: data.committee.items.map((member) =>
        next({
          id: `member-${member.user_id}-${member.event.event_id}`,
          kind: "committee",
          title: member.name,
          subtitle: [
            POSITION_LABELS[member.position] ?? member.position,
            member.division,
            member.event.name,
          ]
            .filter(Boolean)
            .join(" \u00b7 "),
          to: { name: "event-panitia", params: { id: member.event.event_id } },
        }),
      ),
    });
  }

  return list;
});

const flat = computed(() => groups.value.flatMap((group) => group.rows));

async function run() {
  const current = requestId; // bila kata kunci berubah lagi, hasil lama diabaikan

  try {
    const data = await searchApi.search(term.value);
    if (current !== requestId) return;

    results.value = data;
    active.value = -1;
  } catch (e) {
    if (current !== requestId) return;

    results.value = null;
    error.value = apiError(e, "Pencarian gagal. Coba lagi.");
  } finally {
    if (current === requestId) loading.value = false;
  }
}

watch(query, () => {
  clearTimeout(timer);
  requestId++;
  active.value = -1;
  error.value = "";

  if (!ready.value) {
    results.value = null;
    loading.value = false;
    return;
  }

  loading.value = true;
  timer = setTimeout(run, 250);
});

watch(active, (value) => {
  if (value >= 0)
    nextTick(() =>
      document
        .getElementById(`gs-opt-${value}`)
        ?.scrollIntoView({ block: "nearest" }),
    );
});

function openMobile() {
  mobileOpen.value = true;
  open.value = true;
  nextTick(() => input.value?.focus());
}

function close() {
  open.value = false;
  mobileOpen.value = false;
  active.value = -1;
}

function go(row) {
  // t membuat halaman tujuan membaca ulang pencarian walau alamatnya sama
  const to =
    row.kind === "document"
      ? { ...row.to, query: { ...row.to.query, t: Date.now() } }
      : row.to;

  router.push(to);
  query.value = "";
  close();
}

function onKey(event) {
  const total = flat.value.length;

  if (event.key === "ArrowDown") {
    event.preventDefault();
    open.value = true;
    if (total) active.value = (active.value + 1) % total;
  } else if (event.key === "ArrowUp") {
    event.preventDefault();
    if (total) active.value = (active.value - 1 + total) % total;
  } else if (event.key === "Enter") {
    if (active.value >= 0 && flat.value[active.value]) {
      event.preventDefault();
      go(flat.value[active.value]);
    }
  } else if (event.key === "Escape") {
    close();
    input.value?.blur();
  }
}

function onOutside(event) {
  if (root.value && !root.value.contains(event.target)) close();
}

// Tombol "/" memfokuskan pencarian (hanya di layar lebar, dan tidak saat sedang mengetik di kolom lain)
function onShortcut(event) {
  if (event.key !== "/" || event.ctrlKey || event.metaKey || event.altKey)
    return;
  if (!window.matchMedia("(min-width: 640px)").matches) return;

  const tag = event.target?.tagName;
  if (
    ["INPUT", "TEXTAREA", "SELECT"].includes(tag) ||
    event.target?.isContentEditable
  )
    return;

  event.preventDefault();
  input.value?.focus();
}

onMounted(() => {
  document.addEventListener("mousedown", onOutside);
  window.addEventListener("keydown", onShortcut);
});

onBeforeUnmount(() => {
  clearTimeout(timer);
  document.removeEventListener("mousedown", onOutside);
  window.removeEventListener("keydown", onShortcut);
});
</script>

<template>
  <div ref="root" class="min-w-0 sm:max-w-110 sm:flex-1">
    <!-- Layar kecil: hanya ikon, membuka bilah pencarian penuh -->
    <button
      v-if="!mobileOpen"
      type="button"
      class="flex size-10 items-center justify-center rounded-[10px] text-muted hover:bg-canvas sm:hidden"
      aria-label="Cari"
      @click="openMobile"
    >
      <svg
        width="20"
        height="20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
      >
        <circle cx="11" cy="11" r="6.5" />
        <path d="M16 16l4.5 4.5" />
      </svg>
    </button>

    <div
      :class="
        mobileOpen
          ? 'fixed inset-x-0 top-0 z-50 flex h-18 items-center gap-3 border-b border-line bg-surface px-4 sm:static sm:z-auto sm:block sm:h-auto sm:border-0 sm:bg-transparent sm:p-0'
          : 'hidden sm:block'
      "
    >
      <div class="relative w-full min-w-0 flex-1 sm:flex-none">
        <svg
          class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-faint"
          width="18"
          height="18"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
          aria-hidden="true"
        >
          <circle cx="11" cy="11" r="6.5" />
          <path d="M16 16l4.5 4.5" />
        </svg>
        <input
          ref="input"
          v-model="query"
          type="text"
          role="combobox"
          autocomplete="off"
          spellcheck="false"
          maxlength="100"
          placeholder="Cari event, dokumen, atau panitia"
          aria-label="Pencarian"
          aria-controls="global-search-list"
          :aria-expanded="open"
          :aria-activedescendant="active >= 0 ? `gs-opt-${active}` : undefined"
          class="h-10 w-full rounded-[10px] border border-line bg-canvas pr-9 pl-10 text-sm placeholder:text-faint focus:border-primary focus:bg-surface focus:ring-2 focus:ring-primary/30 focus:outline-none"
          @focus="open = true"
          @keydown="onKey"
        />
        <kbd
          v-if="!open && !query"
          class="pointer-events-none absolute top-1/2 right-3 hidden -translate-y-1/2 rounded-md border border-line bg-surface px-1.5 text-[11px] font-bold text-faint sm:block"
        >
          /
        </kbd>

        <!-- Hasil -->
        <div
          v-if="open"
          id="global-search-list"
          role="listbox"
          aria-label="Hasil pencarian"
          class="absolute top-full right-0 left-0 z-40 mt-2 max-h-[65vh] overflow-y-auto rounded-xl border border-line bg-surface p-2 shadow-sm"
        >
          <p v-if="!ready" class="px-3 py-3 text-sm text-muted">
            gunakan kata kunci
          </p>
          <p
            v-else-if="error"
            class="px-3 py-3 text-sm text-danger"
            role="alert"
          >
            {{ error }}
          </p>
          <p
            v-else-if="loading && !results"
            class="px-3 py-3 text-sm text-muted"
          >
            Mencari...
          </p>
          <p
            v-else-if="results && !groups.length"
            class="px-3 py-3 text-sm text-muted"
          >
            Tidak ada hasil untuk &ldquo;{{ term }}&rdquo;. Coba kata kunci
            lain.
          </p>

          <div v-else :class="loading ? 'opacity-60' : ''">
            <section
              v-for="group in groups"
              :key="group.key"
              class="mb-1 last:mb-0"
            >
              <p
                class="px-3 pt-2 pb-1 text-[11px] font-extrabold tracking-wide text-muted uppercase"
              >
                {{ group.title }}
              </p>
              <ul>
                <li
                  v-for="row in group.rows"
                  :id="`gs-opt-${row.index}`"
                  :key="row.id"
                  role="option"
                  :aria-selected="active === row.index"
                  class="cursor-pointer rounded-lg px-3 py-2.5"
                  :class="
                    active === row.index ? 'bg-primary-tint' : 'hover:bg-canvas'
                  "
                  @click="go(row)"
                  @mousemove="active = row.index"
                >
                  <span v-if="row.all" class="text-sm font-bold text-primary">{{
                    row.title
                  }}</span>
                  <template v-else>
                    <p class="truncate text-sm font-bold">
                      <template v-for="(piece, i) in parts(row.title)" :key="i">
                        <mark
                          v-if="piece.match"
                          class="rounded bg-gold-tint px-0.5 text-inherit"
                          >{{ piece.text }}</mark
                        >
                        <template v-else>{{ piece.text }}</template>
                      </template>
                    </p>
                    <p class="truncate text-xs text-muted">
                      {{ row.subtitle }}
                    </p>
                  </template>
                </li>
              </ul>
              <p v-if="group.more > 0" class="px-3 pb-1 text-xs text-faint">
                dan {{ group.more }} hasil lainnya. Persempit kata kunci.
              </p>
            </section>
          </div>
        </div>
      </div>

      <button
        v-if="mobileOpen"
        type="button"
        class="shrink-0 text-sm font-bold text-primary sm:hidden"
        @click="close"
      >
        Tutup
      </button>
    </div>
  </div>
</template>
