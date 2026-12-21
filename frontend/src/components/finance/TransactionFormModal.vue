<script setup>
import { computed, reactive, ref, watch } from "vue";
import { documentUrls, documentsApi } from "@/api/documents";
import { transactionsApi } from "@/api/finance";
import { sponsorshipsApi } from "@/api/sponsors";
import { downloadFile } from "@/utils/download";
import { apiError, fieldErrors } from "@/utils/errors";
import { formatFileSize, formatRupiah } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseMoneyInput from "@/components/ui/BaseMoneyInput.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import FileDropzone from "@/components/documents/FileDropzone.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, required: true },
  transaction: { type: Object, default: null }, // kosong = catat baru, terisi = ubah
  budgets: { type: Array, default: () => [] },
  canViewLogs: Boolean,
});
const emit = defineEmits(["saved"]);

const INCOME_SUGGESTIONS = ["Sponsor", "Pendaftaran", "Donasi", "Lainnya"];

const isEdit = computed(() => !!props.transaction);
const isRejected = computed(() => props.transaction?.status === "ditolak");
const currentProof = computed(() => props.transaction?.proof ?? null);

const form = reactive({
  type: "pengeluaran",
  category: "",
  amount: null,
  transaction_date: "",
  description: "",
  sponsorship_id: "",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);

const deals = ref([]);
const rejection = ref(null); // { note, by } untuk transaksi yang ditolak

// Bukti: 'keep' | 'remove' (bila sudah ada), 'none' (bila belum ada), 'upload', 'existing'
const proofMode = ref("none");
const proofFile = ref(null);
const proofDocId = ref("");
const eventDocs = ref([]);
const docsLoading = ref(false);
const docsError = ref("");
const proofDownloading = ref(false);

const deleteOpen = ref(false);
const deleting = ref(false);

const isExpense = computed(() => form.type === "pengeluaran");

const categoryOptions = computed(() => [
  { value: "", label: "Pilih kategori anggaran" },
  ...props.budgets.map((budget) => ({
    value: budget.category,
    label: budget.category,
  })),
]);

const sponsorOptions = computed(() =>
  isExpense.value
    ? [{ value: "", label: "Hanya untuk pemasukan sponsor" }]
    : [
        { value: "", label: "Tidak ditautkan" },
        ...deals.value.map((item) => ({
          value: item.sponsorship_id,
          label: `${item.sponsor?.name} (${formatRupiah(item.value)})`,
        })),
      ],
);

const proofChoices = computed(() =>
  currentProof.value
    ? [
        { value: "keep", label: "Pertahankan bukti ini" },
        { value: "upload", label: "Ganti dengan berkas baru" },
        { value: "existing", label: "Pilih dokumen lain" },
        { value: "remove", label: "Lepas bukti" },
      ]
    : [
        { value: "none", label: "Tanpa bukti" },
        { value: "upload", label: "Unggah berkas" },
        { value: "existing", label: "Pilih dari Dokumen" },
      ],
);

const docOptions = computed(() => [
  {
    value: "",
    label: docsLoading.value ? "Memuat dokumen..." : "Pilih dokumen",
  },
  ...eventDocs.value.map((doc) => ({
    value: doc.document_id,
    label: `${doc.title} (${doc.category})`,
  })),
]);

// Tanggal lokal hari ini sebagai YYYY-MM-DD, tanpa konversi zona waktu
function todayLocal() {
  const d = new Date();
  const pad = (n) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

async function loadDeals() {
  try {
    const result = await sponsorshipsApi.listByEvent(props.event.event_id);
    deals.value = result.data.filter((item) => item.status === "deal");
  } catch {
    deals.value = [];
  }
}

async function loadEventDocs() {
  docsLoading.value = true;
  docsError.value = "";
  try {
    const result = await documentsApi.list({
      event_id: props.event.event_id,
      per_page: 100,
    });
    eventDocs.value = result.data.filter((doc) => doc.has_file);
  } catch (error) {
    docsError.value = apiError(error);
  } finally {
    docsLoading.value = false;
  }
}

async function loadRejection() {
  rejection.value = null;
  if (!isRejected.value || !props.canViewLogs) return;
  try {
    const logs = await transactionsApi.logs(props.transaction.transaction_id);
    const last = logs.find((log) => log.action === "ditolak");
    if (last)
      rejection.value = {
        note: last.changes?.catatan ?? "",
        by: last.user?.name ?? "",
      };
  } catch {
    // catatan penolakan hanya pelengkap
  }
}

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  deals.value = [];
  rejection.value = null;
  proofFile.value = null;
  proofDocId.value = "";
  eventDocs.value = [];

  if (props.transaction) {
    Object.assign(form, {
      type: props.transaction.type,
      category: props.transaction.category,
      amount: Number(props.transaction.amount),
      transaction_date: props.transaction.transaction_date,
      description: props.transaction.description ?? "",
      sponsorship_id: props.transaction.sponsorship_id ?? "",
    });
    proofMode.value = props.transaction.proof ? "keep" : "none";
    loadRejection();
  } else {
    Object.assign(form, {
      type: "pengeluaran",
      category: "",
      amount: null,
      transaction_date: todayLocal(),
      description: "",
      sponsorship_id: "",
    });
    proofMode.value = "none";
  }
  loadDeals();
});

// Daftar dokumen baru dimuat saat pertama kali dipilih
watch(proofMode, (mode) => {
  if (mode === "existing" && !eventDocs.value.length && !docsLoading.value)
    loadEventDocs();
});

function setType(value) {
  if (form.type === value) return;
  form.type = value;
  // Kategori dan tautan sponsor berbeda untuk tiap jenis, jadi dikosongkan
  form.category = "";
  form.sponsorship_id = "";
  errors.value = { ...errors.value, category: "", sponsorship_id: "" };
}

function validate() {
  const found = {};
  if (!form.category.trim())
    found.category = isExpense.value
      ? "Kategori wajib dipilih."
      : "Kategori wajib diisi.";
  if (form.amount === null || form.amount === undefined)
    found.amount = "Jumlah wajib diisi.";
  else if (form.amount <= 0) found.amount = "Jumlah harus lebih dari nol.";
  if (!form.transaction_date)
    found.transaction_date = "Tanggal transaksi wajib diisi.";
  if (proofMode.value === "upload" && !proofFile.value)
    found.proof_file = "Pilih berkas bukti.";
  if (proofMode.value === "existing" && !proofDocId.value)
    found.proof_document = "Pilih dokumen yang akan dipakai sebagai bukti.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function applyProof(transactionId) {
  if (proofMode.value === "upload")
    await transactionsApi.uploadProof(transactionId, proofFile.value);
  else if (proofMode.value === "existing")
    await transactionsApi.linkProof(transactionId, Number(proofDocId.value));
  else if (proofMode.value === "remove")
    await transactionsApi.removeProof(transactionId);
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = {
    type: form.type,
    category: form.category.trim(),
    amount: form.amount,
    transaction_date: form.transaction_date,
    description: form.description.trim() || null,
    sponsorship_id:
      !isExpense.value && form.sponsorship_id
        ? Number(form.sponsorship_id)
        : null,
  };

  // Langkah 1: simpan transaksinya
  let transactionId;
  try {
    if (isEdit.value) {
      await transactionsApi.update(props.transaction.transaction_id, payload);
      transactionId = props.transaction.transaction_id;
    } else {
      const created = await transactionsApi.create(
        props.event.event_id,
        payload,
      );
      transactionId = created.transaction_id;
    }
  } catch (error) {
    const perField = fieldErrors(error);
    if (Object.keys(perField).length) errors.value = perField;
    else message.value = apiError(error);
    loading.value = false;
    return;
  }

  // Langkah 2: lampirkan bukti. Bila gagal, transaksinya tetap tersimpan.
  const base = isEdit.value
    ? isRejected.value
      ? "Transaksi diperbaiki dan diajukan ulang."
      : "Perubahan disimpan."
    : "Transaksi dicatat dan menunggu persetujuan.";

  try {
    await applyProof(transactionId);
    emit("saved", base);
  } catch (error) {
    const perField = fieldErrors(error);
    const reason =
      perField.file ||
      perField.document_id ||
      perField.status ||
      apiError(error);
    emit(
      "saved",
      `${base} Namun bukti gagal dilampirkan: ${reason} Buka Ubah pada transaksi ini untuk mencoba lagi.`,
      {
        warning: true,
      },
    );
  } finally {
    loading.value = false;
  }
  open.value = false;
}

async function downloadCurrentProof() {
  proofDownloading.value = true;
  try {
    await downloadFile(
      documentUrls.download(currentProof.value.document_id),
      currentProof.value.original_name,
    );
  } catch (error) {
    message.value = error.message;
  } finally {
    proofDownloading.value = false;
  }
}

async function confirmDelete() {
  deleting.value = true;
  try {
    await transactionsApi.remove(props.transaction.transaction_id);
    deleteOpen.value = false;
    open.value = false;
    emit("saved", "Transaksi dihapus.");
  } catch (error) {
    deleteOpen.value = false;
    message.value = apiError(error);
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="
      isEdit
        ? isRejected
          ? 'Perbaiki transaksi'
          : 'Ubah transaksi'
        : 'Catat transaksi'
    "
    :subtitle="event.name"
    width="max-w-[720px]"
  >
    <form
      id="transaction-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <!-- Alasan penolakan, bila ada -->
      <div
        v-if="isRejected"
        class="rounded-xl bg-danger-tint px-5 py-4 text-[13px] leading-relaxed text-danger"
      >
        <p class="font-bold">Transaksi ini ditolak.</p>
        <p v-if="rejection?.note" class="mt-1">
          Catatan{{ rejection.by ? ` dari ${rejection.by}` : "" }}:
          {{ rejection.note }}
        </p>
        <p class="mt-1 font-medium">
          Setelah diperbaiki, transaksi diajukan ulang untuk persetujuan.
        </p>
      </div>

      <div>
        <p class="mb-1.5 text-[13px] font-bold">
          Jenis transaksi <span class="text-danger">*</span>
        </p>
        <div class="grid grid-cols-2 gap-3" role="radiogroup">
          <button
            type="button"
            role="radio"
            :aria-checked="form.type === 'pemasukan'"
            class="flex h-12 items-center gap-3 rounded-xl border-2 px-4 text-sm transition"
            :class="
              form.type === 'pemasukan'
                ? 'border-primary bg-primary-tint font-bold'
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="setType('pemasukan')"
          >
            <span class="size-2.5 rounded-full bg-primary" /> Pemasukan
          </button>
          <button
            type="button"
            role="radio"
            :aria-checked="form.type === 'pengeluaran'"
            class="flex h-12 items-center gap-3 rounded-xl border-2 px-4 text-sm transition"
            :class="
              form.type === 'pengeluaran'
                ? 'border-danger bg-danger-tint font-bold'
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="setType('pengeluaran')"
          >
            <span class="size-2.5 rounded-full bg-danger" /> Pengeluaran
          </button>
        </div>
      </div>

      <div class="grid gap-5 sm:grid-cols-2">
        <BaseSelect
          v-if="isExpense"
          v-model="form.category"
          label="Kategori"
          required
          :options="categoryOptions"
          :error="errors.category"
          :hint="
            !budgets.length
              ? 'Belum ada kategori anggaran. Tambahkan dulu di panel Anggaran per kategori.'
              : undefined
          "
        />
        <template v-else>
          <BaseInput
            v-model="form.category"
            label="Kategori"
            list="income-categories"
            placeholder="Contoh: Sponsor, Pendaftaran"
            autocomplete="off"
            required
            :error="errors.category"
          />
          <datalist id="income-categories">
            <option
              v-for="item in INCOME_SUGGESTIONS"
              :key="item"
              :value="item"
            />
          </datalist>
        </template>

        <BaseInput
          v-model="form.transaction_date"
          label="Tanggal transaksi"
          type="date"
          required
          :error="errors.transaction_date"
        />
      </div>

      <div class="grid gap-5 sm:grid-cols-2">
        <BaseMoneyInput
          v-model="form.amount"
          label="Jumlah"
          required
          :error="errors.amount"
        />
        <BaseSelect
          v-model="form.sponsorship_id"
          label="Tautkan ke sponsor"
          :options="sponsorOptions"
          :disabled="isExpense"
          :error="errors.sponsorship_id"
          :hint="
            !isExpense && !deals.length
              ? 'Belum ada kesepakatan berstatus Deal di event ini.'
              : undefined
          "
        />
      </div>

      <BaseInput
        v-model="form.description"
        label="Keterangan"
        multiline
        :rows="3"
        placeholder="Contoh: Pembayaran trofi dan piala"
        :error="errors.description"
      />

      <!-- Bukti transaksi -->
      <div>
        <p class="mb-1.5 text-[13px] font-bold">Bukti transaksi</p>

        <div
          v-if="currentProof"
          class="mb-3 flex items-center gap-3 rounded-xl bg-canvas px-4 py-3"
        >
          <svg
            class="shrink-0 text-muted"
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.6"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M6 3h8l4 4v14H6z" />
            <path d="M14 3v4h4" />
          </svg>
          <div
            v-if="currentProof.can_view"
            class="min-w-0 flex-1 leading-tight"
          >
            <p class="truncate text-sm font-bold">
              {{ currentProof.original_name || currentProof.title }}
            </p>
            <p class="mt-0.5 text-xs text-muted">
              {{ currentProof.title
              }}<template v-if="currentProof.size_bytes">
                &middot; {{ formatFileSize(currentProof.size_bytes) }}</template
              >
            </p>
          </div>
          <p v-else class="min-w-0 flex-1 text-sm text-muted">
            Bukti terlampir. Kamu tidak punya akses ke dokumennya.
          </p>
          <button
            v-if="currentProof.can_view"
            type="button"
            class="shrink-0 text-sm font-bold text-primary hover:underline disabled:opacity-50"
            :disabled="proofDownloading"
            @click="downloadCurrentProof"
          >
            {{ proofDownloading ? "Mengunduh..." : "Unduh" }}
          </button>
        </div>

        <div class="flex flex-wrap gap-2.5" role="radiogroup">
          <button
            v-for="choice in proofChoices"
            :key="choice.value"
            type="button"
            role="radio"
            :aria-checked="proofMode === choice.value"
            class="h-10 rounded-full border px-5 text-[13px] transition"
            :class="
              proofMode === choice.value
                ? 'border-2 border-primary bg-primary-tint font-bold text-primary-dark'
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="proofMode = choice.value"
          >
            {{ choice.label }}
          </button>
        </div>

        <div v-if="proofMode === 'upload'" class="mt-3">
          <FileDropzone
            v-model="proofFile"
            compact
            :error="errors.proof_file"
          />
        </div>

        <div v-if="proofMode === 'existing'" class="mt-3">
          <BaseSelect
            v-model="proofDocId"
            :options="docOptions"
            :disabled="docsLoading"
            :error="errors.proof_document || docsError"
            :hint="
              !docsLoading && !eventDocs.length && !docsError
                ? 'Belum ada dokumen berkas di event ini yang bisa kamu lihat.'
                : undefined
            "
          />
        </div>

        <p v-if="proofMode === 'remove'" class="mt-2.5 text-xs text-muted">
          Bukti dilepas dari transaksi ini. Dokumennya tetap ada di tab Dokumen.
        </p>
        <p v-else class="mt-2.5 text-xs leading-relaxed text-muted">
          Berkas baru tersimpan sebagai dokumen berkategori Bukti transaksi,
          bisa dilihat semua panitia, dan tidak dibaca AI. Bukti tidak bisa
          diubah setelah transaksi disetujui.
        </p>
      </div>

      <div
        v-if="!isRejected"
        class="rounded-xl bg-primary-tint px-5 py-4 text-[13px] leading-relaxed font-medium text-primary-dark"
      >
        {{
          isEdit
            ? "Transaksi yang sudah disetujui tidak dapat diubah. Perubahan di sini dicatat di riwayat."
            : "Transaksi baru berstatus Menunggu sampai disetujui oleh Admin atau ketua atau koordinator."
        }}
      </div>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </form>

    <template #footer>
      <button
        v-if="isEdit"
        type="button"
        class="mr-auto self-center text-sm font-bold text-danger hover:underline"
        @click="deleteOpen = true"
      >
        Hapus transaksi
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="transaction-form"
        variant="primary"
        :loading="loading"
      >
        {{
          isEdit
            ? isRejected
              ? "Simpan dan ajukan ulang"
              : "Simpan perubahan"
            : "Simpan transaksi"
        }}
      </BaseButton>
    </template>

    <BaseModal
      v-model="deleteOpen"
      title="Hapus transaksi?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        Transaksi
        <strong class="text-ink">{{ transaction?.category }}</strong> senilai
        <strong class="text-ink">{{
          transaction ? formatRupiah(transaction.amount) : ""
        }}</strong>
        akan dihapus dari daftar. Riwayat penghapusannya tetap tersimpan.
      </p>
      <template #footer>
        <BaseButton @click="deleteOpen = false">Batal</BaseButton>
        <BaseButton variant="danger" :loading="deleting" @click="confirmDelete"
          >Hapus</BaseButton
        >
      </template>
    </BaseModal>
  </BaseModal>
</template>
