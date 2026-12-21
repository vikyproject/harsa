<script setup>
import { computed, reactive, ref, watch } from "vue";
import { committeeApi } from "@/api/committee";
import { usersApi } from "@/api/users";
import { apiError, fieldErrors } from "@/utils/errors";
import { POSITION_LABELS } from "@/utils/format";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseSelect from "@/components/ui/BaseSelect.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  event: { type: Object, required: true },
  member: { type: Object, default: null },
  divisions: { type: Array, default: () => [] },
  isAdmin: Boolean,
});
const emit = defineEmits(["saved"]);

const POSITIONS = [
  "anggota",
  "koordinator",
  "sekretaris",
  "bendahara",
  "ketua",
];
const DEFAULT_DIVISIONS = [
  "Acara",
  "Sponsorship",
  "Dokumentasi",
  "Humas",
  "Konsumsi",
  "Perlengkapan",
];

const isEdit = computed(() => !!props.member);
const memberIsKetua = computed(() => props.member?.position === "ketua");
const eventHasKetua = computed(() => !!props.event.ketua);
// Ketua hanya bisa diubah jabatannya oleh Admin
const lockedAll = computed(
  () => isEdit.value && memberIsKetua.value && !props.isAdmin,
);

const form = reactive({ user_id: "", division: "", position: "anggota" });
const errors = ref({});
const message = ref("");
const loading = ref(false);
const loadingUsers = ref(false);
const usersError = ref("");
const users = ref([]);
const takenIds = ref(new Set());

const suggestions = computed(() => [
  ...new Set([...props.divisions, ...DEFAULT_DIVISIONS]),
]);

const userOptions = computed(() => [
  {
    value: "",
    label: loadingUsers.value ? "Memuat pengguna..." : "Pilih pengguna",
  },
  ...users.value
    .filter((user) => !takenIds.value.has(user.user_id))
    .map((user) => ({
      value: user.user_id,
      label: `${user.name} (${user.email})`,
    })),
]);

function isDisabled(position) {
  if (lockedAll.value) return true;
  if (position !== "ketua") return false;
  if (!props.isAdmin) return true;
  return eventHasKetua.value && !memberIsKetua.value;
}

const positionHint = computed(() => {
  if (lockedAll.value) return "Hanya Admin yang dapat mengubah jabatan ketua.";
  if (!props.isAdmin) return "Hanya Admin yang dapat menunjuk ketua.";
  if (eventHasKetua.value && !memberIsKetua.value) {
    return "Event ini sudah punya ketua. Ubah jabatan ketua saat ini terlebih dahulu.";
  }
  return "";
});

async function loadUsers() {
  loadingUsers.value = true;
  usersError.value = "";
  try {
    const [all, current] = await Promise.all([
      usersApi.options(),
      committeeApi.list(props.event.event_id, { per_page: 100 }),
    ]);
    users.value = all;
    // Pengguna yang sudah menjadi panitia tidak ditawarkan lagi
    takenIds.value = new Set(current.data.map((m) => m.user_id));
  } catch (error) {
    usersError.value = apiError(error);
  } finally {
    loadingUsers.value = false;
  }
}

watch(open, (isOpen) => {
  if (!isOpen) return;
  errors.value = {};
  message.value = "";
  if (isEdit.value) {
    Object.assign(form, {
      user_id: props.member.user_id,
      division: props.member.division ?? "",
      position: props.member.position,
    });
  } else {
    Object.assign(form, { user_id: "", division: "", position: "anggota" });
    loadUsers();
  }
});

function validate() {
  const found = {};
  if (!isEdit.value && !form.user_id) found.user_id = "Pengguna wajib dipilih.";
  if (!form.position) found.position = "Jabatan wajib dipilih.";
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  const payload = {
    division: form.division.trim() || null,
    position: form.position,
  };
  try {
    if (isEdit.value) {
      await committeeApi.update(
        props.event.event_id,
        props.member.committee_member_id,
        payload,
      );
    } else {
      await committeeApi.add(props.event.event_id, {
        user_id: Number(form.user_id),
        ...payload,
      });
    }
    emit(
      "saved",
      isEdit.value ? "Perubahan disimpan." : "Anggota ditambahkan ke panitia.",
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
</script>

<template>
  <BaseModal
    v-model="open"
    :title="isEdit ? 'Ubah anggota panitia' : 'Tambah anggota panitia'"
    :subtitle="event.name"
  >
    <form
      id="member-form"
      class="space-y-5"
      novalidate
      @submit.prevent="submit"
    >
      <!-- Mode tambah: pilih pengguna. Mode ubah: pengguna tidak bisa diganti. -->
      <div
        v-if="isEdit"
        class="flex items-center gap-3 rounded-xl bg-canvas p-4"
      >
        <BaseAvatar :name="member.user?.name" :size="40" />
        <div class="min-w-0 leading-tight">
          <p class="truncate font-bold">{{ member.user?.name }}</p>
          <p class="truncate text-xs text-muted">{{ member.user?.email }}</p>
        </div>
      </div>
      <BaseSelect
        v-else
        v-model="form.user_id"
        label="Pengguna"
        required
        :options="userOptions"
        :disabled="loadingUsers"
        :error="errors.user_id || usersError"
        hint="Hanya akun aktif yang belum menjadi panitia event ini yang tampil."
      />

      <BaseInput
        v-model="form.division"
        label="Divisi"
        list="division-suggestions"
        placeholder="Contoh: Acara, Sponsorship, Dokumentasi"
        autocomplete="off"
        :error="errors.division"
      />
      <datalist id="division-suggestions">
        <option
          v-for="division in suggestions"
          :key="division"
          :value="division"
        />
      </datalist>

      <div>
        <p class="mb-1.5 text-[13px] font-bold">
          Jabatan <span class="text-danger">*</span>
        </p>
        <div class="flex flex-wrap gap-2.5" role="radiogroup">
          <button
            v-for="position in POSITIONS"
            :key="position"
            type="button"
            role="radio"
            :aria-checked="form.position === position"
            :disabled="isDisabled(position)"
            class="h-10 rounded-full border px-5 text-[13px] transition disabled:cursor-not-allowed disabled:opacity-45"
            :class="
              form.position === position
                ? 'border-2 border-primary bg-primary-tint font-bold text-primary-dark'
                : 'border-field bg-surface font-medium hover:bg-canvas'
            "
            @click="form.position = position"
          >
            {{ POSITION_LABELS[position] }}
          </button>
        </div>
        <p v-if="errors.position" class="mt-2 text-xs text-danger">
          {{ errors.position }}
        </p>
        <p v-else-if="positionHint" class="mt-2 text-xs text-muted">
          {{ positionHint }}
        </p>
      </div>

      <div
        class="rounded-xl bg-primary-tint px-5 py-4 text-[13px] leading-relaxed font-medium text-primary-dark"
      >
        Hak akses mengikuti jabatan. Divisi hanya berfungsi sebagai label.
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
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton
        type="submit"
        form="member-form"
        variant="primary"
        :loading="loading"
      >
        {{ isEdit ? "Simpan perubahan" : "Tambahkan anggota" }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
