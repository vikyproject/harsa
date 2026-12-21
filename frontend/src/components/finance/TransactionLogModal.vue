<script setup>
import { ref, watch } from "vue";
import { transactionsApi } from "@/api/finance";
import { apiError } from "@/utils/errors";
import {
  TRANSACTION_STATUS,
  TRANSACTION_TYPE,
  formatDate,
  formatDateTime,
  formatRupiah,
} from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  transaction: { type: Object, default: null },
});

const logs = ref([]);
const loading = ref(false);
const error = ref("");

const ACTION_LABEL = {
  dibuat: "Dibuat",
  diubah: "Diubah",
  dihapus: "Dihapus",
  disetujui: "Disetujui",
  ditolak: "Ditolak",
};
const ACTION_DOT = {
  dibuat: "bg-sage",
  diubah: "bg-warn",
  dihapus: "bg-danger",
  disetujui: "bg-primary",
  ditolak: "bg-danger",
};
const FIELD_LABEL = {
  type: "Jenis",
  category: "Kategori",
  amount: "Jumlah",
  transaction_date: "Tanggal",
  description: "Keterangan",
  sponsorship_id: "Tautan sponsor",
  proof_document_id: "Bukti transaksi",
  status: "Status",
};

function show(field, value) {
  if (value === null || value === undefined || value === "") return "-";
  if (field === "amount") return formatRupiah(value);
  if (field === "transaction_date") return formatDate(value);
  if (field === "type") return TRANSACTION_TYPE[value] ?? value;
  if (field === "status") return TRANSACTION_STATUS[value]?.label ?? value;
  if (field === "sponsorship_id") return "Terhubung ke sponsor";
  if (field === "proof_document_id") return "Terlampir";
  return String(value);
}

// Rincian satu catatan riwayat sebagai daftar baris teks
function details(log) {
  const changes = log.changes;
  if (!changes) return [];

  if (log.action === "diubah") {
    return Object.entries(changes)
      .filter(([field]) => field in FIELD_LABEL)
      .map(
        ([field, value]) =>
          `${FIELD_LABEL[field]}: ${show(field, value.dari)} \u2192 ${show(field, value.ke)}`,
      );
  }
  if (log.action === "dibuat" || log.action === "dihapus") {
    return [
      `${show("type", changes.type)} \u00b7 ${show("category", changes.category)}`,
      `Jumlah ${show("amount", changes.amount)} \u00b7 ${show("transaction_date", changes.transaction_date)}`,
    ];
  }
  return changes.catatan ? [`Catatan: ${changes.catatan}`] : [];
}

async function load() {
  loading.value = true;
  error.value = "";
  logs.value = [];
  try {
    logs.value = await transactionsApi.logs(props.transaction.transaction_id);
  } catch (e) {
    error.value = apiError(e);
  } finally {
    loading.value = false;
  }
}

watch(open, (isOpen) => {
  if (isOpen && props.transaction) load();
});
</script>

<template>
  <BaseModal
    v-model="open"
    title="Riwayat transaksi"
    :subtitle="
      transaction
        ? `${transaction.category} \u00b7 ${formatRupiah(transaction.amount)}`
        : ''
    "
    width="max-w-[560px]"
  >
    <p v-if="loading" class="py-6 text-center text-sm text-muted">Memuat...</p>
    <p v-else-if="error" class="py-6 text-center text-sm text-danger">
      {{ error }}
    </p>
    <p v-else-if="!logs.length" class="py-6 text-center text-sm text-muted">
      Belum ada catatan riwayat.
    </p>

    <ol v-else class="space-y-5">
      <li v-for="log in logs" :key="log.transaction_log_id" class="flex gap-4">
        <span
          class="mt-1.5 size-2.5 shrink-0 rounded-full"
          :class="ACTION_DOT[log.action]"
        />
        <div class="min-w-0 flex-1">
          <p class="text-sm">
            <strong>{{ ACTION_LABEL[log.action] }}</strong>
            <span class="text-muted"> oleh {{ log.user?.name }}</span>
          </p>
          <p class="text-xs text-faint">{{ formatDateTime(log.created_at) }}</p>
          <ul v-if="details(log).length" class="mt-2 space-y-1">
            <li
              v-for="(line, index) in details(log)"
              :key="index"
              class="text-[13px] text-muted"
            >
              {{ line }}
            </li>
          </ul>
        </div>
      </li>
    </ol>

    <template #footer>
      <BaseButton @click="open = false">Tutup</BaseButton>
    </template>
  </BaseModal>
</template>
