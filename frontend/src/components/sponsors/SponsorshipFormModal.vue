<script setup>
import { computed, reactive, ref, watch } from "vue";
import { sponsorsApi, sponsorshipsApi } from "@/api/sponsors";
import { useToastStore } from "@/stores/toast";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseMoneyInput from "@/components/ui/BaseMoneyInput.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";
import SponsorFormModal from "@/components/sponsors/SponsorFormModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, required: true },
  sponsorship: { type: Object, default: null }, // kosong = tambah, terisi = ubah
  takenSponsorIds: { type: Array, default: () => [] }, // sponsor yang sudah punya kesepakatan di event ini
});
const emit = defineEmits(["saved"]);

const toast = useToastStore();

// Kelas ditulis lengkap agar terbaca oleh Tailwind
const STATUSES = [
  {
    value: "prospek",
    label: "Prospek",
    dot: "bg-sage",
    on: "border-sage bg-soft",
  },
  {
    value: "dihubungi",
    label: "Dihubungi",
    dot: "bg-warn",
    on: "border-warn bg-warn-tint",
  },
  {
    value: "deal",
    label: "Deal",
    dot: "bg-primary",
    on: "border-primary bg-primary-tint",
  },
  {
    value: "ditolak",
    label: "Ditolak",
    dot: "bg-danger",
    on: "border-danger bg-danger-tint",
  },
];

const isEdit = computed(() => !!props.sponsorship);

const form = reactive({
  sponsor_id: "",
  package_name: "",
  value: null,
  status: "prospek",
  obligations: "",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);

const sponsors = ref([]);
const sponsorsLoading = ref(false);
const sponsorsError = ref("");
const sponsorModalOpen = ref(false);

const deleteOpen = ref(false);
const deleting = ref(false);

const sponsorOptions = computed(() => [
  {
    value: "",
    label: sponsorsLoading.value ? "Memuat sponsor..." : "Pilih sponsor",
  },
  ...sponsors.value
    .filter((sponsor) => !props.takenSponsorIds.includes(sponsor.sponsor_id))
    .map((sponsor) => ({ value: sponsor.sponsor_id, label: sponsor.name })),
]);

async function loadSponsors() {
  sponsorsLoading.value = true;
  sponsorsError.value = "";
  try {
    const result = await sponsorsApi.list({ per_page: 100, sort: "nama" });
    sponsors.value = result.data;
  } catch (error) {
    sponsorsError.value = apiError(error);
  } finally {
    sponsorsLoading.value = false;
  }
}

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  if (props.sponsorship) {
    Object.assign(form, {
      sponsor_id: props.sponsorship.sponsor_id,
      package_name: props.sponsorship.package_name,
      value: Number(props.sponsorship.value),
      status: props.sponsorship.status,
      obligations: props.sponsorship.obligations ?? "",
    });
  } else {
    Object.assign(form, {
      sponsor_id: "",
      package_name: "",
      value: null,
      status: "prospek",
      obligations: "",
    });
    loadSponsors(); // dimuat ulang setiap dibuka agar sponsor yang baru ditambahkan ikut muncul
  }
});

// Sponsor baru dibuat dari dalam form ini: langsung terpilih
async function onSponsorSaved(sponsor) {
  toast.success("Sponsor ditambahkan.");
  await loadSponsors();
  form.sponsor_id = sponsor.sponsor_id;
  errors.value = { ...errors.value, sponsor_id: "" };
}

function validate() {
  const found = {};
  if (!isEdit.value && !form.sponsor_id)
    found.sponsor_id = "Sponsor wajib dipilih.";
  if (!form.package_name.trim()) found.package_name = "Nama paket wajib diisi.";
  if (form.value === null || form.value === undefined)
    found.value = "Nilai kesepakatan wajib diisi.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = {
    package_name: form.package_name.trim(),
    value: form.value,
    status: form.status,
    obligations: form.obligations.trim() || null,
  };
  try {
    if (isEdit.value) {
      await sponsorshipsApi.update(props.sponsorship.sponsorship_id, payload);
    } else {
      await sponsorshipsApi.create(props.event.event_id, {
        sponsor_id: Number(form.sponsor_id),
        ...payload,
      });
    }
    emit(
      "saved",
      isEdit.value ? "Kesepakatan diperbarui." : "Kesepakatan ditambahkan.",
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
    await sponsorshipsApi.remove(props.sponsorship.sponsorship_id);
    deleteOpen.value = false;
    open.value = false;
    emit("saved", "Kesepakatan sponsor dihapus.");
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
    :title="isEdit ? 'Ubah kesepakatan sponsor' : 'Tambah kesepakatan sponsor'"
    :subtitle="event.name"
    width="max-w-[720px]"
  >
    <form
      id="sponsorship-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <!-- Mode ubah: sponsor tidak bisa diganti. Mode tambah: pilih atau buat sponsor. -->
      <div
        v-if="isEdit"
        class="flex items-center gap-3 rounded-xl bg-canvas p-4"
      >
        <BaseAvatar :name="sponsorship.sponsor?.name" :size="40" />
        <div class="min-w-0 leading-tight">
          <p class="truncate font-bold">{{ sponsorship.sponsor?.name }}</p>
          <p
            v-if="sponsorship.sponsor?.contact_person"
            class="truncate text-xs text-muted"
          >
            Kontak: {{ sponsorship.sponsor.contact_person }}
          </p>
        </div>
      </div>
      <div v-else>
        <BaseSelect
          v-model="form.sponsor_id"
          label="Sponsor"
          required
          :options="sponsorOptions"
          :disabled="sponsorsLoading"
          :error="errors.sponsor_id || sponsorsError"
        />
        <button
          type="button"
          class="mt-2 text-xs font-bold text-primary hover:underline"
          @click="sponsorModalOpen = true"
        >
          Belum ada di daftar? Tambah sponsor baru
        </button>
      </div>

      <div class="grid gap-5 sm:grid-cols-2">
        <BaseInput
          v-model="form.package_name"
          label="Paket"
          placeholder="Contoh: Paket Emas"
          required
          :error="errors.package_name"
        />
        <BaseMoneyInput
          v-model="form.value"
          label="Nilai kesepakatan"
          required
          :error="errors.value"
        />
      </div>

      <div>
        <p class="mb-1.5 text-[13px] font-bold">
          Status negosiasi <span class="text-danger">*</span>
        </p>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" role="radiogroup">
          <button
            v-for="status in STATUSES"
            :key="status.value"
            type="button"
            role="radio"
            :aria-checked="form.status === status.value"
            class="flex h-12 items-center gap-3 rounded-xl border-2 px-4 text-sm transition"
            :class="
              form.status === status.value
                ? [status.on, 'font-bold']
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="form.status = status.value"
          >
            <span class="size-2.5 rounded-full" :class="status.dot" />
            {{ status.label }}
          </button>
        </div>
        <p v-if="errors.status" class="mt-1.5 text-xs text-danger">
          {{ errors.status }}
        </p>
      </div>

      <BaseInput
        v-model="form.obligations"
        label="Kewajiban timbal balik"
        multiline
        :rows="3"
        placeholder="Contoh: Logo di spanduk dan siaran langsung"
        :error="errors.obligations"
      />

      <div
        class="rounded-xl bg-primary-tint px-5 py-4 text-[13px] leading-relaxed font-medium text-primary-dark"
      >
        Setelah berstatus Deal, nilai kesepakatan bisa dicatat sebagai pemasukan
        di tab Financial.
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
        Hapus kesepakatan
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="sponsorship-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Simpan kesepakatan" }}
      </BaseButton>
    </template>

    <SponsorFormModal v-model="sponsorModalOpen" @saved="onSponsorSaved" />

    <BaseModal
      v-model="deleteOpen"
      title="Hapus kesepakatan?"
      width="max-w-[480px]"
    >
      <p class="text-sm leading-relaxed text-muted">
        Kesepakatan dengan
        <strong class="text-ink">{{ sponsorship?.sponsor?.name }}</strong> di
        event ini akan dihapus. Data sponsornya tetap ada dan bisa dipakai lagi.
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
