<script setup>
import { computed, reactive, ref, watch } from "vue";
import { committeeApi } from "@/api/committee";
import { risksApi } from "@/api/risks";
import { apiError, fieldErrors } from "@/utils/errors";
import {
  POSITION_LABELS,
  RISK_LEVEL,
  RISK_SCALE,
  RISK_STATUS,
  riskLevel,
} from "@/utils/format";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePill from "@/components/ui/BasePill.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, required: true },
  risk: { type: Object, default: null }, // kosong = tambah, terisi = ubah
  categories: { type: Array, default: () => [] }, // kategori yang sudah ada, untuk saran
  prefill: { type: Object, default: null }, // isian awal saat menambah (misalnya dari usulan AI)
});
const emit = defineEmits(["saved"]);

const DEFAULT_CATEGORIES = [
  "Cuaca",
  "Teknis",
  "Keuangan",
  "Keamanan",
  "Peserta",
  "Perizinan",
  "Logistik",
];

const isEdit = computed(() => !!props.risk);

const form = reactive({
  title: "",
  description: "",
  category: "",
  likelihood: null,
  impact: null,
  mitigation: "",
  owner_id: "",
  status: "terbuka",
});
const errors = ref({});
const message = ref("");
const loading = ref(false);

const members = ref([]);
const membersLoading = ref(false);
const membersError = ref("");

const deleteOpen = ref(false);
const deleting = ref(false);

const categorySuggestions = computed(() => [
  ...new Set([...props.categories, ...DEFAULT_CATEGORIES]),
]);

const ownerOptions = computed(() => [
  {
    value: "",
    label: membersLoading.value ? "Memuat panitia..." : "Belum ditentukan",
  },
  ...members.value.map((member) => ({
    value: member.user_id,
    label: `${member.user?.name} (${POSITION_LABELS[member.position]})`,
  })),
]);

const statusOptions = Object.entries(RISK_STATUS).map(([value, meta]) => ({
  value,
  label: meta.label,
}));

// Pratinjau skor: muncul setelah kemungkinan dan dampak sama-sama dipilih
const score = computed(() =>
  form.likelihood && form.impact ? form.likelihood * form.impact : null,
);
const level = computed(() => (score.value ? riskLevel(score.value) : null));

async function loadMembers() {
  membersLoading.value = true;
  membersError.value = "";
  try {
    const result = await committeeApi.list(props.event.event_id, {
      per_page: 100,
    });
    members.value = result.data;
  } catch (error) {
    membersError.value = apiError(error);
  } finally {
    membersLoading.value = false;
  }
}

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  members.value = [];

  if (props.risk) {
    Object.assign(form, {
      title: props.risk.title,
      description: props.risk.description ?? "",
      category: props.risk.category ?? "",
      likelihood: props.risk.likelihood,
      impact: props.risk.impact,
      mitigation: props.risk.mitigation ?? "",
      owner_id: props.risk.owner_id ?? "",
      status: props.risk.status,
    });
  } else {
    Object.assign(form, {
      title: props.prefill?.title ?? "",
      description: props.prefill?.description ?? "",
      category: props.prefill?.category ?? "",
      likelihood: props.prefill?.likelihood ?? null,
      impact: props.prefill?.impact ?? null,
      mitigation: props.prefill?.mitigation ?? "",
      owner_id: "",
      status: "terbuka",
    });
  }
  loadMembers();
});

function validate() {
  const found = {};
  if (!form.title.trim()) found.title = "Judul risiko wajib diisi.";
  if (!form.likelihood) found.likelihood = "Kemungkinan wajib dipilih.";
  if (!form.impact) found.impact = "Dampak wajib dipilih.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = {
    title: form.title.trim(),
    description: form.description.trim() || null,
    category: form.category.trim() || null,
    likelihood: form.likelihood,
    impact: form.impact,
    mitigation: form.mitigation.trim() || null,
    owner_id: form.owner_id ? Number(form.owner_id) : null,
    status: form.status,
  };
  try {
    if (isEdit.value) await risksApi.update(props.risk.risk_id, payload);
    else await risksApi.create(props.event.event_id, payload);
    emit("saved", isEdit.value ? "Risiko diperbarui." : "Risiko ditambahkan.");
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
    await risksApi.remove(props.risk.risk_id);
    deleteOpen.value = false;
    open.value = false;
    emit("saved", "Risiko dihapus.");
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
    :title="isEdit ? 'Ubah risiko' : 'Tambah risiko'"
    :subtitle="event.name"
    width="max-w-[720px]"
  >
    <form id="risk-form" class="space-y-5" novalidate @submit.prevent="submit">
      <p
        v-if="prefill && !isEdit"
        class="rounded-[10px] bg-gold-tint px-4 py-3 text-[13px] leading-relaxed text-gold-ink"
      >
        Isian ini berasal dari usulan AI. Periksa isinya, sesuaikan angkanya,
        dan pilih penanggung jawab sebelum menyimpan.
      </p>
      <BaseInput
        v-model="form.title"
        label="Judul risiko"
        placeholder="Contoh: Hujan deras saat pertandingan"
        required
        :error="errors.title"
      />

      <div class="grid gap-5 sm:grid-cols-2">
        <div>
          <BaseInput
            v-model="form.category"
            label="Kategori"
            list="risk-categories"
            placeholder="Contoh: Cuaca, Teknis"
            autocomplete="off"
            :error="errors.category"
          />
          <datalist id="risk-categories">
            <option
              v-for="item in categorySuggestions"
              :key="item"
              :value="item"
            />
          </datalist>
        </div>
        <BaseSelect
          v-model="form.status"
          label="Status"
          :options="statusOptions"
          :error="errors.status"
        />
      </div>

      <BaseInput
        v-model="form.description"
        label="Deskripsi"
        multiline
        :rows="2"
        placeholder="Apa yang bisa terjadi, dan kapan"
        :error="errors.description"
      />

      <!-- Kemungkinan dan dampak -->
      <div class="grid gap-5 sm:grid-cols-2">
        <div>
          <p class="mb-1.5 text-[13px] font-bold">
            Kemungkinan <span class="text-danger">*</span>
          </p>
          <div
            class="grid grid-cols-5 gap-2"
            role="radiogroup"
            aria-label="Kemungkinan"
          >
            <button
              v-for="value in 5"
              :key="value"
              type="button"
              role="radio"
              :aria-checked="form.likelihood === value"
              :title="RISK_SCALE.likelihood[value - 1]"
              class="h-11 rounded-[10px] border-2 text-sm transition"
              :class="
                form.likelihood === value
                  ? 'border-primary bg-primary-tint font-extrabold text-primary-dark'
                  : 'border-field bg-surface font-bold hover:bg-canvas'
              "
              @click="form.likelihood = value"
            >
              {{ value }}
            </button>
          </div>
          <p
            class="mt-1.5 min-h-4 text-xs"
            :class="errors.likelihood ? 'text-danger' : 'text-muted'"
          >
            {{
              errors.likelihood ||
              (form.likelihood
                ? RISK_SCALE.likelihood[form.likelihood - 1]
                : "1 = sangat jarang, 5 = hampir pasti")
            }}
          </p>
        </div>

        <div>
          <p class="mb-1.5 text-[13px] font-bold">
            Dampak <span class="text-danger">*</span>
          </p>
          <div
            class="grid grid-cols-5 gap-2"
            role="radiogroup"
            aria-label="Dampak"
          >
            <button
              v-for="value in 5"
              :key="value"
              type="button"
              role="radio"
              :aria-checked="form.impact === value"
              :title="RISK_SCALE.impact[value - 1]"
              class="h-11 rounded-[10px] border-2 text-sm transition"
              :class="
                form.impact === value
                  ? 'border-primary bg-primary-tint font-extrabold text-primary-dark'
                  : 'border-field bg-surface font-bold hover:bg-canvas'
              "
              @click="form.impact = value"
            >
              {{ value }}
            </button>
          </div>
          <p
            class="mt-1.5 min-h-4 text-xs"
            :class="errors.impact ? 'text-danger' : 'text-muted'"
          >
            {{
              errors.impact ||
              (form.impact
                ? RISK_SCALE.impact[form.impact - 1]
                : "1 = sangat kecil, 5 = sangat besar")
            }}
          </p>
        </div>
      </div>

      <!-- Pratinjau skor -->
      <div
        class="flex items-center justify-between gap-4 rounded-xl border border-line bg-canvas px-5 py-4"
      >
        <div>
          <p class="text-xs font-medium text-muted">Skor risiko</p>
          <p class="mt-0.5 text-xs text-muted">
            Kemungkinan x dampak, dihitung otomatis
          </p>
        </div>
        <div v-if="score" class="flex items-center gap-3">
          <span class="text-2xl font-extrabold">{{ score }}</span>
          <BasePill :tone="RISK_LEVEL[level].tone">{{
            RISK_LEVEL[level].label
          }}</BasePill>
        </div>
        <span v-else class="text-sm text-faint"
          >Pilih kemungkinan dan dampak</span
        >
      </div>

      <BaseInput
        v-model="form.mitigation"
        label="Rencana mitigasi"
        multiline
        :rows="3"
        placeholder="Langkah untuk mencegah atau mengurangi dampaknya"
        :error="errors.mitigation"
      />

      <BaseSelect
        v-model="form.owner_id"
        label="Penanggung jawab"
        :options="ownerOptions"
        :disabled="membersLoading"
        :error="errors.owner_id || membersError"
        hint="Dipilih dari panitia event ini."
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
        Hapus risiko
      </button>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="risk-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Simpan risiko" }}
      </BaseButton>
    </template>

    <BaseModal v-model="deleteOpen" title="Hapus risiko?" width="max-w-[480px]">
      <p class="text-sm leading-relaxed text-muted">
        Risiko <strong class="text-ink">{{ risk?.title }}</strong> akan dihapus
        dari daftar event ini. Kalau risikonya hanya sudah tidak relevan, ubah
        statusnya menjadi Ditutup supaya riwayatnya tetap ada.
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
