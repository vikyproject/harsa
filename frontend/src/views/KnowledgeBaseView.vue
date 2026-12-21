<script setup>
import { computed, nextTick, onMounted, ref } from "vue";
import { eventsApi } from "@/api/events";
import { knowledgeApi } from "@/api/knowledge";
import { useAuthStore } from "@/stores/auth";
import { apiError } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import ChatComposer from "@/components/knowledge/ChatComposer.vue";
import ChatMessage from "@/components/knowledge/ChatMessage.vue";
import DocumentReadModal from "@/components/documents/DocumentReadModal.vue";

const PRIVACY_KEY = "harsa_kb_privacy_ok";
const MAX_QUESTION = 500;

const EXAMPLES = [
  "Bagaimana alur persetujuan pengeluaran dana?",
  "Apa saja tugas sekretaris?",
  "Kapan laporan pertanggungjawaban harus diserahkan?",
  "Apa syarat dan prosedur kerja sama dengan sponsor?",
];

const auth = useAuthStore();

const status = ref(null);
const statusError = ref("");
const events = ref([]);
const eventId = ref("");

const messages = ref([]);
const input = ref("");
const sending = ref(false);
const scroller = ref(null);
const composer = ref(null);

const readOpen = ref(false);
const readTarget = ref(null);

const privacyAck = ref(true); // diperbarui saat dimuat; bawaan true agar banner tidak berkedip
let requestToken = 0;
let nextId = 1;

const eventOptions = computed(() => [
  { value: "", label: "Semua event" },
  ...events.value.map((event) => ({
    value: event.event_id,
    label: event.name,
  })),
]);
const noIndexed = computed(
  () => status.value !== null && status.value.indexed_documents === 0,
);
const canManageIndex = computed(() => auth.canUploadDocuments);

onMounted(() => {
  try {
    privacyAck.value = localStorage.getItem(PRIVACY_KEY) === "1";
  } catch {
    privacyAck.value = false;
  }

  knowledgeApi
    .status()
    .then((result) => (status.value = result))
    .catch((error) => (statusError.value = apiError(error)));

  eventsApi
    .list({ per_page: 50 })
    .then((result) => (events.value = result.data))
    .catch(() => {});
});

function acknowledgePrivacy() {
  privacyAck.value = true;
  try {
    localStorage.setItem(PRIVACY_KEY, "1");
  } catch {
    // tanpa penyimpanan, banner muncul lagi di kunjungan berikutnya
  }
}

// Riwayat yang dikirim: hanya pasangan pertanyaan dan jawaban yang berhasil menemukan sesuatu
function buildHistory() {
  const turns = [];
  const list = messages.value;

  for (let i = 0; i + 1 < list.length; i += 2) {
    const question = list[i];
    const answer = list[i + 1];
    if (
      question.role === "user" &&
      answer.role === "assistant" &&
      !answer.loading &&
      !answer.error &&
      answer.found
    ) {
      turns.push(
        { role: "user", text: question.text.slice(0, 600) },
        { role: "assistant", text: answer.text.slice(0, 600) },
      );
    }
  }

  return turns.slice(-8);
}

function scrollTo(position) {
  nextTick(() => {
    const element = scroller.value;
    if (!element) return;
    if (position === "bottom")
      element.scrollTo({ top: element.scrollHeight, behavior: "smooth" });
  });
}

// Setelah jawaban datang, gulir ke awal jawaban (bukan ke dasar) agar jawaban panjang tetap terbaca dari atas
function scrollToMessage(id) {
  nextTick(() =>
    document
      .getElementById(`msg-${id}`)
      ?.scrollIntoView({ behavior: "smooth", block: "start" }),
  );
}

async function send(textOverride) {
  const question = (
    typeof textOverride === "string" ? textOverride : input.value
  ).trim();
  if (question.length < 3 || sending.value) return;

  const history = buildHistory();
  const token = ++requestToken;

  messages.value.push(
    { id: nextId++, role: "user", text: question },
    { id: nextId++, role: "assistant", loading: true },
  );
  // Diubah lewat elemen di dalam larik reaktif, bukan lewat objek asal, supaya tampilan ikut berubah
  const reply = messages.value[messages.value.length - 1];

  input.value = "";
  sending.value = true;
  scrollTo("bottom");

  try {
    const result = await knowledgeApi.ask({
      question,
      history,
      event_id: eventId.value || undefined,
    });
    if (token !== requestToken) return; // percakapan sudah direset

    Object.assign(reply, {
      loading: false,
      text: result.answer,
      found: result.found,
      sources: result.sources,
      meta: result.meta,
    });
    scrollToMessage(reply.id);
  } catch (error) {
    if (token !== requestToken) return;

    const code = error.response?.status;
    const text = apiError(
      error,
      "Jawaban tidak dapat disusun saat ini. Coba lagi sebentar lagi.",
    );
    const seconds = Number(text.match(/(\d+)\s*detik/)?.[1] ?? 0);

    Object.assign(reply, {
      loading: false,
      error: text,
      retryable: !error.response || code === 429 || code === 503,
      retryAt: seconds > 0 ? Date.now() + seconds * 1000 : null,
    });
    scrollTo("bottom");
  } finally {
    if (token === requestToken) sending.value = false;
  }
}

function retry(id) {
  const index = messages.value.findIndex((message) => message.id === id);
  if (index < 1) return;

  const question = messages.value[index - 1].text;
  messages.value.splice(index - 1, 2);
  send(question);
}

function newChat() {
  requestToken++; // jawaban yang masih berjalan diabaikan
  messages.value = [];
  sending.value = false;
  input.value = "";
  composer.value?.focus();
}

function useExample(text) {
  input.value = text;
  composer.value?.focus();
}

function openRead(source) {
  readTarget.value = source;
  readOpen.value = true;
}
</script>

<template>
  <div class="mx-auto flex h-[calc(100vh-8.5rem)] min-h-140 max-w-4xl flex-col">
    <!-- Kepala -->
    <div class="shrink-0">
      <h1 class="text-[28px] leading-tight font-extrabold">Knowledge Base</h1>
      <p class="mt-1 text-sm text-muted">
        Tanya jawab dari dokumen organisasi yang bisa kamu akses
      </p>

      <div v-if="status" class="mt-4 flex flex-wrap items-center gap-2.5">
        <span
          class="rounded-full bg-primary-tint px-3.5 py-1.5 text-xs font-bold text-primary-dark"
        >
          {{ status.indexed_documents }} dari
          {{ status.eligible_documents }} dokumen dapat dicari
        </span>
        <span
          v-if="status.pending_documents"
          class="rounded-full bg-gold-tint px-3.5 py-1.5 text-xs font-bold text-gold-ink"
        >
          {{ status.pending_documents }} sedang diindeks
        </span>
        <RouterLink
          v-if="status.failed_documents"
          :to="{ name: 'dokumen' }"
          class="rounded-full bg-danger-tint px-3.5 py-1.5 text-xs font-bold text-danger hover:underline"
        >
          {{ status.failed_documents }} gagal diindeks
        </RouterLink>
      </div>
      <p v-else-if="statusError" class="mt-3 text-sm text-danger">
        {{ statusError }}
      </p>

      <p
        v-if="status && !status.ai_ready"
        class="mt-4 rounded-xl bg-warn-tint px-5 py-3.5 text-[13px] font-medium text-warn"
      >
        Layanan AI belum dikonfigurasi di server, jadi pertanyaan belum bisa
        dijawab.
        <template v-if="auth.isAdmin"
          >Isi GEMINI_API_KEY dan GEMINI_CHAT_MODEL di backend/.env.</template
        >
        <template v-else>Hubungi admin organisasi.</template>
      </p>

      <div
        v-if="!privacyAck"
        class="mt-4 rounded-xl border border-gold/40 bg-gold-tint px-5 py-4 text-[13px] leading-relaxed text-gold-ink"
      >
        <p class="font-bold">Sebelum bertanya, perlu kamu ketahui</p>
        <p class="mt-1.5">
          Pertanyaan dan kutipan dokumen yang relevan dikirim ke
          <strong>Google Gemini</strong> untuk menyusun jawaban. Dokumen yang
          ditandai Rahasia tidak pernah dikirim. Bila server memakai kuota
          gratis Gemini, Google dapat memakai isi yang dikirim untuk
          mengembangkan produknya, jadi jangan menanyakan data pribadi yang
          sensitif. Jawaban dibuat AI dan bisa keliru; periksa sumbernya.
        </p>
        <BaseButton class="mt-3" size="sm" @click="acknowledgePrivacy"
          >Mengerti</BaseButton
        >
      </div>
    </div>

    <!-- Percakapan -->
    <div
      ref="scroller"
      class="mt-5 min-h-0 flex-1 space-y-5 overflow-y-auto pr-1"
      aria-live="polite"
    >
      <!-- Belum ada dokumen yang bisa dicari -->
      <div
        v-if="noIndexed && !messages.length"
        class="rounded-2xl border border-dashed border-field px-6 py-12 text-center"
      >
        <p class="text-base font-extrabold">
          Belum ada dokumen yang bisa dicari
        </p>
        <p class="mx-auto mt-2 max-w-md text-sm text-muted">
          <template v-if="status.eligible_documents === 0">
            Belum ada dokumen yang bisa kamu akses. Dokumen yang ditandai
            Rahasia tidak pernah dibaca AI.
          </template>
          <template v-else-if="status.pending_documents">
            {{ status.pending_documents }} dokumen sedang diindeks. Muat ulang
            halaman ini beberapa saat lagi.
          </template>
          <template v-else>
            Ada {{ status.eligible_documents }} dokumen, tetapi belum ada yang
            selesai diindeks.
            <template v-if="!status.auto_index"
              >Pengindeksan otomatis dimatikan, jadi dokumen diindeks
              manual.</template
            >
          </template>
        </p>
        <RouterLink
          v-if="canManageIndex"
          :to="{ name: 'dokumen' }"
          class="mt-5 inline-block text-sm font-bold text-primary hover:underline"
        >
          Kelola dokumen
        </RouterLink>
      </div>

      <!-- Sambutan -->
      <div v-else-if="!messages.length" class="px-2 py-8 text-center">
        <span
          class="mx-auto flex size-12 items-center justify-center rounded-full bg-sidebar text-gold"
        >
          <svg
            width="24"
            height="24"
            viewBox="0 0 24 24"
            fill="currentColor"
            aria-hidden="true"
          >
            <path
              d="M12 2l1.8 5.4L19 9l-5.2 1.6L12 16l-1.8-5.4L5 9l5.2-1.6zM19 14l.9 2.6L22.5 17.5l-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9z"
            />
          </svg>
        </span>
        <h2 class="mt-4 text-xl font-extrabold">
          Tanyakan apa saja dari dokumen organisasi
        </h2>
        <p class="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-muted">
          Jawaban hanya disusun dari dokumen yang boleh kamu lihat, lengkap
          dengan sumbernya. Dokumen Rahasia tidak pernah dibaca AI.
        </p>

        <p class="mt-6 text-xs font-bold tracking-wide text-muted uppercase">
          Contoh pertanyaan
        </p>
        <div class="mt-3 flex flex-wrap justify-center gap-2.5">
          <button
            v-for="example in EXAMPLES"
            :key="example"
            type="button"
            class="rounded-full border border-line bg-surface px-4 py-2 text-[13px] font-medium transition hover:border-primary/50 hover:bg-canvas"
            @click="useExample(example)"
          >
            {{ example }}
          </button>
        </div>
      </div>

      <ChatMessage
        v-for="message in messages"
        :key="message.id"
        :message="message"
        @retry="retry"
        @read="openRead"
      />
    </div>

    <!-- Kotak pertanyaan -->
    <div class="shrink-0 pt-4">
      <ChatComposer
        ref="composer"
        v-model="input"
        :disabled="sending"
        :max="MAX_QUESTION"
        placeholder="Tulis pertanyaanmu, lalu tekan Enter"
        @send="send()"
      />

      <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <BaseSelect
          v-model="eventId"
          :options="eventOptions"
          size="sm"
          class="w-56"
          aria-label="Batasi pada event"
        />
        <BaseButton v-if="messages.length" size="sm" @click="newChat"
          >Percakapan baru</BaseButton
        >
      </div>

      <p class="mt-3 text-xs leading-relaxed text-faint">
        Jawaban dibuat AI dari dokumen, periksa sumbernya. Pertanyaan dikirim ke
        Google Gemini dan tidak disimpan di server; riwayat percakapan hanya ada
        di layar ini.
      </p>
    </div>

    <DocumentReadModal v-model="readOpen" :document="readTarget" />
  </div>
</template>
