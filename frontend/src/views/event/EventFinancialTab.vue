<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { documentUrls } from "@/api/documents";
import { financeApi, transactionsApi } from "@/api/finance";
import { useEventContext } from "@/composables/useEventContext";
import { useToastStore } from "@/stores/toast";
import { downloadFile } from "@/utils/download";
import { apiError } from "@/utils/errors";
import { TRANSACTION_STATUS, formatDate, formatRupiah } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import BudgetFormModal from "@/components/finance/BudgetFormModal.vue";
import BudgetPanel from "@/components/finance/BudgetPanel.vue";
import DecisionModal from "@/components/finance/DecisionModal.vue";
import FinanceSummaryCards from "@/components/finance/FinanceSummaryCards.vue";
import TransactionFormModal from "@/components/finance/TransactionFormModal.vue";
import TransactionLogModal from "@/components/finance/TransactionLogModal.vue";

const PER_PAGE = 10;

const { event } = useEventContext();
const toast = useToastStore();

// Ringkasan dan anggaran
const summary = ref(null);
const budgets = ref([]);
const budgetTotals = ref({ planned: "0.00", spent: "0.00" });
const overviewLoading = ref(true);
const overviewError = ref("");

// Transaksi
const transactions = ref([]);
const meta = ref({});
const abilities = ref({
  manage_finance: false,
  approve: false,
  view_logs: false,
});
const loading = ref(true);
const loadError = ref("");
const page = ref(1);
const filters = reactive({ type: "", status: "" });

// Dialog persetujuan dan riwayat
const decisionOpen = ref(false);
const decisionTarget = ref(null);
const decisionValue = ref("disetujui");
const logOpen = ref(false);
const logTarget = ref(null);

// Dialog form transaksi dan anggaran
const txFormOpen = ref(false);
const txEditing = ref(null);
const budgetFormOpen = ref(false);
const budgetEditing = ref(null);

const proofDownloadingId = ref(null);

const typeOptions = [
  { value: "", label: "Semua jenis" },
  { value: "pemasukan", label: "Pemasukan" },
  { value: "pengeluaran", label: "Pengeluaran" },
];
const statusOptions = [
  { value: "", label: "Semua status" },
  { value: "menunggu", label: "Menunggu" },
  { value: "disetujui", label: "Disetujui" },
  { value: "ditolak", label: "Ditolak" },
];

const showActions = computed(
  () =>
    abilities.value.view_logs ||
    transactions.value.some(
      (tx) => tx.abilities?.can_approve || tx.abilities?.can_edit || tx.proof,
    ),
);

let overviewRequestId = 0;
let listRequestId = 0;

async function loadOverview() {
  const current = ++overviewRequestId;
  overviewLoading.value = true;
  overviewError.value = "";
  try {
    const [summaryResult, budgetResult] = await Promise.all([
      financeApi.summary(event.value.event_id),
      financeApi.budgets(event.value.event_id),
    ]);
    if (current !== overviewRequestId) return;
    summary.value = summaryResult;
    budgets.value = budgetResult.data;
    budgetTotals.value = budgetResult.totals;
  } catch (error) {
    if (current === overviewRequestId) overviewError.value = apiError(error);
  } finally {
    if (current === overviewRequestId) overviewLoading.value = false;
  }
}

async function loadTransactions() {
  const current = ++listRequestId;
  loading.value = true;
  loadError.value = "";
  try {
    const result = await transactionsApi.list(event.value.event_id, {
      type: filters.type || undefined,
      status: filters.status || undefined,
      page: page.value,
      per_page: PER_PAGE,
    });
    if (current !== listRequestId) return;
    transactions.value = result.data;
    meta.value = result.meta;
    abilities.value = result.abilities;

    // Halaman terakhir menjadi kosong: mundur satu halaman
    if (!result.data.length && page.value > 1) {
      page.value -= 1;
      return loadTransactions();
    }
  } catch (error) {
    if (current === listRequestId) loadError.value = apiError(error);
  } finally {
    if (current === listRequestId) loading.value = false;
  }
}

function refreshAll() {
  return Promise.all([loadOverview(), loadTransactions()]);
}

watch(
  () => [filters.type, filters.status],
  () => {
    page.value = 1;
    loadTransactions();
  },
);

function goTo(target) {
  page.value = target;
  loadTransactions();
}

function showPending() {
  filters.type = "";
  filters.status = "menunggu";
}

function openCreateTransaction() {
  txEditing.value = null;
  txFormOpen.value = true;
}

function openEditTransaction(transaction) {
  txEditing.value = transaction;
  txFormOpen.value = true;
}

function openCreateBudget() {
  budgetEditing.value = null;
  budgetFormOpen.value = true;
}

function openEditBudget(budget) {
  budgetEditing.value = budget;
  budgetFormOpen.value = true;
}

function openDecision(transaction, decision) {
  decisionTarget.value = transaction;
  decisionValue.value = decision;
  decisionOpen.value = true;
}

function openLogs(transaction) {
  logTarget.value = transaction;
  logOpen.value = true;
}

async function downloadProof(tx) {
  proofDownloadingId.value = tx.transaction_id;
  try {
    await downloadFile(
      documentUrls.download(tx.proof.document_id),
      tx.proof.original_name,
    );
  } catch (error) {
    toast.error(error.message);
  } finally {
    proofDownloadingId.value = null;
  }
}

// Dipakai semua form: tampilkan pesan lalu muat ulang ringkasan dan tabel.
// Pesan peringatan (misalnya bukti gagal dilampirkan) tampil sebagai toast merah.
function onSaved(message, options) {
  if (options?.warning) toast.error(message);
  else toast.success(message);
  refreshAll();
}

onMounted(refreshAll);
watch(() => event.value?.event_id, refreshAll);
</script>

<template>
  <div class="space-y-6">
    <p v-if="overviewError" class="text-center text-sm text-danger">
      {{ overviewError }}
      <button
        type="button"
        class="ml-1 font-bold underline"
        @click="loadOverview"
      >
        Coba lagi
      </button>
    </p>

    <template v-else>
      <FinanceSummaryCards v-if="summary" :summary="summary" />
      <div v-else class="h-29.5 animate-pulse rounded-2xl bg-line/60" />

      <!-- Transaksi yang menunggu belum masuk hitungan -->
      <div
        v-if="summary && summary.pending.count > 0"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-warn-tint px-5 py-3.5 text-[13px] font-medium text-warn"
      >
        <p>
          {{ summary.pending.count }} transaksi menunggu persetujuan (pemasukan
          {{ formatRupiah(summary.pending.income_total) }}, pengeluaran
          {{ formatRupiah(summary.pending.expense_total) }}). Belum dihitung di
          angka di atas.
        </p>
        <button type="button" class="font-bold underline" @click="showPending">
          Lihat
        </button>
      </div>
    </template>

    <div
      class="grid items-start gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]"
    >
      <BudgetPanel
        :budgets="budgets"
        :totals="budgetTotals"
        :loading="overviewLoading"
        :can-manage="abilities.manage_finance"
        @add="openCreateBudget"
        @edit="openEditBudget"
      />

      <BaseCard :padded="false">
        <div
          class="flex flex-wrap items-center justify-between gap-3 px-6 pt-6"
        >
          <h2 class="text-base font-extrabold">Transaksi</h2>
          <div class="flex flex-wrap items-center gap-3">
            <BaseSelect
              v-model="filters.type"
              :options="typeOptions"
              size="sm"
              class="w-36"
            />
            <BaseSelect
              v-model="filters.status"
              :options="statusOptions"
              size="sm"
              class="w-36"
            />
            <BaseButton
              v-if="abilities.manage_finance"
              variant="primary"
              size="sm"
              @click="openCreateTransaction"
            >
              Catat transaksi
            </BaseButton>
          </div>
        </div>

        <p v-if="loadError" class="px-6 py-10 text-center text-sm text-danger">
          {{ loadError }}
          <button
            type="button"
            class="ml-1 font-bold underline"
            @click="loadTransactions"
          >
            Coba lagi
          </button>
        </p>

        <div v-else class="mt-4 overflow-x-auto">
          <table class="w-full min-w-155 text-left text-sm">
            <thead>
              <tr class="border-y border-line text-xs text-muted">
                <th class="px-6 py-3 font-medium">Tanggal</th>
                <th class="px-3 py-3 font-medium">Keterangan</th>
                <th class="px-3 py-3 text-right font-medium">Jumlah</th>
                <th class="px-3 py-3 font-medium">Status</th>
                <th v-if="showActions" class="px-6 py-3 text-right font-medium">
                  Aksi
                </th>
              </tr>
            </thead>
            <tbody :class="loading ? 'opacity-60' : ''">
              <tr
                v-for="tx in transactions"
                :key="tx.transaction_id"
                class="border-b border-line last:border-0"
              >
                <td class="px-6 py-3.5 whitespace-nowrap text-muted">
                  {{ formatDate(tx.transaction_date) }}
                </td>
                <td class="px-3 py-3.5">
                  <p class="font-semibold">
                    {{ tx.description || tx.category }}
                  </p>
                  <p class="mt-0.5 text-xs text-muted">
                    {{ tx.category }}
                    <template v-if="tx.sponsor">
                      &middot; {{ tx.sponsor.name }}</template
                    >
                    <template v-if="tx.recorder">
                      &middot; dicatat {{ tx.recorder.name }}</template
                    >
                    <template v-if="tx.proof"> &middot; ada bukti</template>
                  </p>
                </td>
                <td
                  class="px-3 py-3.5 text-right font-bold whitespace-nowrap"
                  :class="tx.type === 'pemasukan' ? 'text-primary-dark' : ''"
                >
                  {{ tx.type === "pemasukan" ? "+" : "-" }}
                  {{ formatRupiah(tx.amount) }}
                </td>
                <td class="px-3 py-3.5">
                  <BasePill :tone="TRANSACTION_STATUS[tx.status].tone">{{
                    TRANSACTION_STATUS[tx.status].label
                  }}</BasePill>
                </td>
                <td
                  v-if="showActions"
                  class="px-6 py-3.5 text-right whitespace-nowrap"
                >
                  <template v-if="tx.abilities?.can_approve">
                    <button
                      type="button"
                      class="mr-4 font-bold text-primary hover:underline"
                      @click="openDecision(tx, 'disetujui')"
                    >
                      Setujui
                    </button>
                    <button
                      type="button"
                      class="mr-4 font-bold text-danger hover:underline"
                      @click="openDecision(tx, 'ditolak')"
                    >
                      Tolak
                    </button>
                  </template>
                  <button
                    v-if="tx.abilities?.can_edit"
                    type="button"
                    class="mr-4 font-bold text-primary hover:underline"
                    @click="openEditTransaction(tx)"
                  >
                    {{ tx.status === "ditolak" ? "Perbaiki" : "Ubah" }}
                  </button>
                  <button
                    v-if="tx.proof?.can_view && tx.proof.has_file"
                    type="button"
                    class="mr-4 font-bold text-primary hover:underline disabled:opacity-50"
                    :disabled="proofDownloadingId === tx.transaction_id"
                    @click="downloadProof(tx)"
                  >
                    {{
                      proofDownloadingId === tx.transaction_id
                        ? "Mengunduh..."
                        : "Bukti"
                    }}
                  </button>
                  <span
                    v-else-if="tx.proof && !tx.proof.can_view"
                    class="mr-4 text-xs text-faint"
                    >Bukti (tanpa akses)</span
                  >
                  <button
                    v-if="abilities.view_logs"
                    type="button"
                    class="font-bold text-muted hover:text-ink hover:underline"
                    @click="openLogs(tx)"
                  >
                    Riwayat
                  </button>
                </td>
              </tr>
            </tbody>
          </table>

          <p
            v-if="loading && !transactions.length"
            class="px-6 py-12 text-center text-sm text-muted"
          >
            Memuat...
          </p>
          <div
            v-else-if="!loading && !transactions.length"
            class="px-6 py-12 text-center"
          >
            <p class="text-sm text-muted">
              {{
                filters.type || filters.status
                  ? "Tidak ada transaksi yang cocok dengan filter ini."
                  : "Belum ada transaksi."
              }}
            </p>
            <BaseButton
              v-if="
                abilities.manage_finance && !filters.type && !filters.status
              "
              class="mt-4"
              variant="primary"
              size="sm"
              @click="openCreateTransaction"
            >
              Catat transaksi pertama
            </BaseButton>
          </div>
        </div>

        <div
          v-if="meta.total"
          class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-4"
        >
          <p class="text-[13px] text-muted">
            Menampilkan {{ meta.from }}-{{ meta.to }} dari
            {{ meta.total }} transaksi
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
    </div>

    <p class="text-xs text-muted">
      Semua panitia dapat melihat data keuangan. Mencatat transaksi dan mengatur
      anggaran hanya untuk Admin dan bendahara; menyetujui atau menolak hanya
      untuk Admin, ketua, dan koordinator, dan tidak boleh untuk transaksi yang
      dicatatnya sendiri.
    </p>

    <TransactionFormModal
      v-model="txFormOpen"
      :event="event"
      :transaction="txEditing"
      :budgets="budgets"
      :can-view-logs="abilities.view_logs"
      @saved="onSaved"
    />
    <BudgetFormModal
      v-model="budgetFormOpen"
      :event="event"
      :budget="budgetEditing"
      @saved="onSaved"
    />
    <DecisionModal
      v-model="decisionOpen"
      :transaction="decisionTarget"
      :decision="decisionValue"
      @done="onSaved"
    />
    <TransactionLogModal v-model="logOpen" :transaction="logTarget" />
  </div>
</template>
