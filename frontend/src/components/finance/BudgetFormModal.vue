<script setup>
import { computed, reactive, ref, watch } from "vue";
import { financeApi } from "@/api/finance";
import { apiError, fieldErrors } from "@/utils/errors";
import { formatRupiah } from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseMoneyInput from "@/components/ui/BaseMoneyInput.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, required: true },
  budget: { type: Object, default: null }, // kosong = tambah, terisi = ubah jumlah
});
const emit = defineEmits(["saved"]);

const isEdit = computed(() => !!props.budget);

const form = reactive({ category: "", planned_amount: null });
const errors = ref({});
const message = ref("");
const loading = ref(false);
const deleteOpen = ref(false);
const deleting = ref(false);

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  Object.assign(form, {
    category: props.budget?.category ?? "",
    planned_amount: props.budget ? Number(props.budget.planned_amount) : null,
  });
});

function validate() {
  const found = {};
  if (!isEdit.value && !form.category.trim())
    found.category = "Nama kategori wajib diisi.";
  if (form.planned_amount === null || form.planned_amount === undefined) {
    found.planned_amount = "Jumlah anggaran wajib diisi.";
  }
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  try {
    if (isEdit.value) {
      await financeApi.updateBudget(props.budget.budget_id, {
        planned_amount: form.planned_amount,
      });
    } else {
      await financeApi.createBudget(props.event.event_id, {
        category: form.category.trim(),
        planned_amount: form.planned_amount,
      });
    }
    emit(
      "saved",
      isEdit.value
        ? "Jumlah anggaran diperbarui."
        : "Kategori anggaran ditambahkan.",
    );
    open.value = false;
  } catch (error) {
    const perField = fieldErrors(error);
    if (Object.keys(perField).length) errors.value = perField;
    else message.value = apiError(error);
  } finally {
    loading.value = false;
  }
}

async function confirmDelete() {
  deleting.value = true;
  try {
    await financeApi.removeBudget(props.budget.budget_id);
    deleteOpen.value = false;
    open.value = false;
    emit("saved", "Kategori anggaran dihapus.");
  } catch (error) {
    deleteOpen.value = false;
    // Biasanya karena kategori sudah dipakai transaksi pengeluaran
    message.value = fieldErrors(error).category || apiError(error);
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    :title="isEdit ? 'Ubah anggaran' : 'Tambah kategori anggaran'"
    :subtitle="event.name"
    width="max-w-[520px]"
  >
    <form
      id="budget-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <div v-if="isEdit" class="rounded-xl bg-canvas px-5 py-4">
        <p class="text-xs text-muted">Kategori</p>
        <p class="mt-1 font-bold">{{ budget.category }}</p>
        <p class="mt-2 text-xs text-muted">
          Terpakai {{ formatRupiah(budget.spent) }}. Nama kategori tidak bisa
          diubah; untuk menggantinya, hapus lalu buat ulang.
        </p>
      </div>
      <BaseInput
        v-else
        v-model="form.category"
        label="Nama kategori"
        placeholder="Contoh: Konsumsi"
        required
        :error="errors.category"
      />

      <BaseMoneyInput
        v-model="form.planned_amount"
        label="Jumlah anggaran"
        required
        :error="errors.planned_amount"
      />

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
        Hapus kategori
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="budget-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Simpan kategori" }}
      </BaseButton>
    </template>

    <BaseModal
      v-model="deleteOpen"
      title="Hapus kategori?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        Kategori <strong class="text-ink">{{ budget?.category }}</strong> akan
        dihapus dari anggaran event ini. Kategori yang sudah dipakai transaksi
        pengeluaran tidak bisa dihapus.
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
