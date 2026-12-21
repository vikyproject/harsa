<script setup>
import { ref, watch } from "vue";
import { transactionsApi } from "@/api/finance";
import { apiError } from "@/utils/errors";
import { TRANSACTION_TYPE, formatDate, formatRupiah } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  transaction: { type: Object, default: null },
  decision: { type: String, default: "disetujui" }, // 'disetujui' atau 'ditolak'
});
const emit = defineEmits(["done"]);

const note = ref("");
const loading = ref(false);
const message = ref("");

watch(open, (isOpen) => {
  if (isOpen) {
    note.value = "";
    message.value = "";
  }
});

async function submit() {
  message.value = "";
  loading.value = true;
  try {
    await transactionsApi.setStatus(
      props.transaction.transaction_id,
      props.decision,
      note.value.trim(),
    );
    emit(
      "done",
      props.decision === "disetujui"
        ? "Transaksi disetujui."
        : "Transaksi ditolak.",
    );
    open.value = false;
  } catch (error) {
    message.value = apiError(error);
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="
      decision === 'disetujui' ? 'Setujui transaksi?' : 'Tolak transaksi?'
    "
    width="max-w-[520px]"
  >
    <div v-if="transaction" class="space-y-5">
      <dl class="space-y-3 rounded-xl bg-canvas p-4 text-sm">
        <div class="flex justify-between gap-4">
          <dt class="text-muted">Jenis</dt>
          <dd class="font-bold">
            {{ TRANSACTION_TYPE[transaction.type] }} &middot;
            {{ transaction.category }}
          </dd>
        </div>
        <div class="flex justify-between gap-4">
          <dt class="text-muted">Jumlah</dt>
          <dd class="font-extrabold">{{ formatRupiah(transaction.amount) }}</dd>
        </div>
        <div class="flex justify-between gap-4">
          <dt class="text-muted">Tanggal</dt>
          <dd class="font-bold">
            {{ formatDate(transaction.transaction_date) }}
          </dd>
        </div>
        <div v-if="transaction.description" class="flex justify-between gap-4">
          <dt class="text-muted">Keterangan</dt>
          <dd class="text-right font-medium">{{ transaction.description }}</dd>
        </div>
        <div class="flex justify-between gap-4">
          <dt class="text-muted">Dicatat oleh</dt>
          <dd class="font-medium">{{ transaction.recorder?.name }}</dd>
        </div>
      </dl>

      <BaseInput
        v-model="note"
        label="Catatan (opsional)"
        multiline
        :rows="3"
        :placeholder="
          decision === 'ditolak'
            ? 'Contoh: Nota tidak lengkap'
            : 'Catatan untuk bendahara'
        "
        :hint="
          decision === 'ditolak'
            ? 'Catatan tersimpan di riwayat. Bendahara bisa memperbaiki dan mengajukan ulang.'
            : undefined
        "
      />

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </div>

    <template #footer>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        :variant="decision === 'disetujui' ? 'primary' : 'danger'"
        :loading="loading"
        @click="submit"
      >
        {{ decision === "disetujui" ? "Setujui" : "Tolak" }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
