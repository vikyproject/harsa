<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { organizationApi } from "@/api/organization";
import { usersApi } from "@/api/users";
import { useOrganizationStore } from "@/stores/organization";
import { useToastStore } from "@/stores/toast";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseInput from "@/components/ui/BaseInput.vue";

const MAX_LOGO_BYTES = 2 * 1024 * 1024;
const LOGO_TYPES = ["image/png", "image/jpeg"];

const organization = useOrganizationStore();
const toast = useToastStore();

const form = reactive({ name: "", description: "", contact_email: "" });
const errors = ref({});
const message = ref("");
const loading = ref(true);
const loadError = ref("");
const saving = ref(false);
const logoLoading = ref(false);
const fileInput = ref(null);
const stats = reactive({ activeUsers: null, admins: null });

const dirty = computed(
  () =>
    !!organization.data &&
    (form.name !== (organization.data.name ?? "") ||
      form.description !== (organization.data.description ?? "") ||
      form.contact_email !== (organization.data.contact_email ?? "")),
);

function fill() {
  form.name = organization.data?.name ?? "";
  form.description = organization.data?.description ?? "";
  form.contact_email = organization.data?.contact_email ?? "";
  errors.value = {};
  message.value = "";
}

async function load() {
  loading.value = true;
  loadError.value = "";
  try {
    organization.set(await organizationApi.get());
    fill();
  } catch (error) {
    loadError.value = apiError(error);
  } finally {
    loading.value = false;
  }
}

async function loadStats() {
  try {
    const [active, admins] = await Promise.all([
      usersApi.list({ status: "aktif", per_page: 1 }),
      usersApi.list({ role: "admin", status: "aktif", per_page: 1 }),
    ]);
    stats.activeUsers = active.meta.total;
    stats.admins = admins.meta.total;
  } catch {
    // Ringkasan bersifat pelengkap; halaman tetap berfungsi tanpanya
  }
}

function validate() {
  const found = {};
  if (!form.name.trim()) found.name = "Nama organisasi wajib diisi.";
  if (
    form.contact_email.trim() &&
    !/^\S+@\S+\.\S+$/.test(form.contact_email.trim())
  ) {
    found.contact_email = "Format email tidak valid.";
  }
  errors.value = found;
  return Object.keys(found).length === 0;
}

async function save() {
  message.value = "";
  if (!validate()) return;

  saving.value = true;
  try {
    const updated = await organizationApi.update({
      name: form.name.trim(),
      description: form.description.trim() || null,
      contact_email: form.contact_email.trim() || null,
    });
    organization.set(updated);
    fill();
    toast.success("Profil organisasi disimpan.");
  } catch (error) {
    const perField = fieldErrors(error);
    if (Object.keys(perField).length) errors.value = perField;
    else message.value = apiError(error);
  } finally {
    saving.value = false;
  }
}

async function onFileChosen(event) {
  const file = event.target.files?.[0];
  event.target.value = ""; // agar file yang sama bisa dipilih ulang
  if (!file) return;

  if (!LOGO_TYPES.includes(file.type)) {
    toast.error("Logo harus berformat PNG atau JPG.");
    return;
  }
  if (file.size > MAX_LOGO_BYTES) {
    toast.error("Ukuran logo maksimal 2 MB.");
    return;
  }

  logoLoading.value = true;
  try {
    organization.set(await organizationApi.uploadLogo(file));
    toast.success("Logo diperbarui.");
  } catch (error) {
    toast.error(fieldErrors(error).logo || apiError(error));
  } finally {
    logoLoading.value = false;
  }
}

onMounted(() => {
  load();
  loadStats();
});
</script>

<template>
  <div>
    <h1 class="text-[28px] leading-tight font-extrabold">Organisasi</h1>
    <p class="mt-1 text-sm text-muted">
      Profil organisasi yang tampil di seluruh aplikasi
    </p>

    <p v-if="loadError" class="mt-8 text-sm text-danger">
      {{ loadError }}
      <button type="button" class="ml-1 font-bold underline" @click="load">
        Coba lagi
      </button>
    </p>

    <div v-else class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
      <BaseCard class="max-w-3xl">
        <h2 class="text-base font-extrabold">Profil organisasi</h2>

        <!-- Logo -->
        <div class="mt-6 flex items-center gap-6">
          <div
            class="flex size-28 shrink-0 items-center justify-center overflow-hidden rounded-[22px] bg-sidebar"
          >
            <img
              v-if="organization.data?.logo_url"
              :src="organization.data.logo_url"
              alt="Logo organisasi"
              class="size-full object-cover"
            />
            <svg
              v-else
              width="48"
              height="48"
              viewBox="0 0 48 48"
              aria-hidden="true"
            >
              <rect width="48" height="48" rx="14" fill="#1b7f5c" />
              <path d="M12 24L24 12L36 24L24 36Z" fill="#f2a900" />
            </svg>
          </div>
          <div>
            <input
              ref="fileInput"
              type="file"
              accept="image/png,image/jpeg"
              class="hidden"
              @change="onFileChosen"
            />
            <BaseButton :loading="logoLoading" @click="fileInput.click()"
              >Ganti logo</BaseButton
            >
            <p class="mt-2 text-xs text-muted">
              Format PNG atau JPG, maksimal 2 MB.
            </p>
          </div>
        </div>

        <form class="mt-8 space-y-5" novalidate @submit.prevent="save">
          <BaseInput
            v-model="form.name"
            label="Nama organisasi"
            required
            :disabled="loading"
            :error="errors.name"
          />
          <BaseInput
            v-model="form.description"
            label="Deskripsi"
            multiline
            :rows="4"
            :disabled="loading"
            :error="errors.description"
          />
          <BaseInput
            v-model="form.contact_email"
            label="Email kontak"
            type="email"
            placeholder="organisasi@kampus.ac.id"
            :disabled="loading"
            :error="errors.contact_email"
          />

          <p
            v-if="message"
            class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
            role="alert"
          >
            {{ message }}
          </p>

          <div class="flex gap-3 pt-2">
            <BaseButton
              type="submit"
              variant="primary"
              :loading="saving"
              :disabled="!dirty"
            >
              Simpan perubahan
            </BaseButton>
            <BaseButton :disabled="!dirty || saving" @click="fill"
              >Batal</BaseButton
            >
          </div>
        </form>
      </BaseCard>

      <div>
        <BaseCard>
          <h2 class="text-base font-extrabold">Ringkasan</h2>
          <dl class="mt-4 divide-y divide-line">
            <div class="flex items-center justify-between py-3.5">
              <dt class="text-sm text-muted">Pengguna aktif</dt>
              <dd class="text-xl font-extrabold">
                {{ stats.activeUsers ?? "-" }}
              </dd>
            </div>
            <div class="flex items-center justify-between py-3.5">
              <dt class="text-sm text-muted">Admin organisasi</dt>
              <dd class="text-xl font-extrabold">{{ stats.admins ?? "-" }}</dd>
            </div>
          </dl>
        </BaseCard>
        <p class="mt-4 px-1 text-xs leading-relaxed text-muted">
          Hanya Admin yang dapat mengubah profil organisasi. Pengguna lain
          melihatnya saja.
        </p>
      </div>
    </div>
  </div>
</template>
