<script setup>
import { computed, reactive, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import { apiError, fieldErrors } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseInput from "@/components/ui/BaseInput.vue";

const auth = useAuthStore();
const router = useRouter();
const route = useRoute();

const form = reactive({ email: "", password: "" });
const errors = reactive({ email: "", password: "" });
const message = ref("");
const loading = ref(false);
const showPassword = ref(false);
const idleNotice = computed(() => route.query.reason === "idle");

function validate() {
  errors.email = "";
  errors.password = "";

  if (!form.email.trim()) errors.email = "Email wajib diisi.";
  else if (!/^\S+@\S+\.\S+$/.test(form.email.trim()))
    errors.email = "Format email tidak valid.";

  if (!form.password) errors.password = "Kata sandi wajib diisi.";

  return !errors.email && !errors.password;
}

async function submit() {
  message.value = "";
  if (!validate()) return;

  loading.value = true;
  try {
    await auth.login(form.email.trim(), form.password);

    // Hanya terima alamat tujuan di dalam aplikasi
    const redirect = route.query.redirect;
    const target =
      typeof redirect === "string" &&
      redirect.startsWith("/") &&
      !redirect.startsWith("//");
    router.push(target ? redirect : { name: "dashboard" });
  } catch (error) {
    const perField = fieldErrors(error);
    if (perField.email || perField.password) {
      errors.email = perField.email || "";
      errors.password = perField.password || "";
    } else {
      message.value = apiError(error);
    }
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <div class="flex min-h-screen">
    <!-- Panel kiri -->
    <aside
      class="hidden flex-col justify-between bg-sidebar p-16 lg:flex lg:w-[42%]"
    >
      <div class="flex items-center gap-3.5">
        <img
          src="@/assets/logo ukm esport.png"
          alt="Logo Harsa"
          width="44"
          height="44"
          class="shrink-0 object-contain"
        />
        <div>
          <p class="text-xl leading-tight font-extrabold text-white">Harsa</p>
          <p class="text-[13px] font-medium text-sidebar-muted">
            Event Organizer Manajemen
          </p>
        </div>
      </div>

      <div>
        <h2 class="text-[52px] leading-[1.15] font-extrabold text-white">
          Kelola event<br />organisasi dari<br />satu tempat.
        </h2>
        <p class="mt-6 text-lg leading-relaxed text-sidebar-text">
          Panitia, sponsor, keuangan, dan dokumen<br />terkumpul dalam satu
          sistem.
        </p>
      </div>

      <!-- Motif bagan gugur -->
      <svg
        viewBox="0 0 610 218"
        class="w-full max-w-130"
        fill="none"
        aria-hidden="true"
      >
        <g stroke="#2b6b55" stroke-width="2">
          <rect x="1" y="1" width="150" height="38" rx="10" />
          <rect x="1" y="61" width="150" height="38" rx="10" />
          <rect x="1" y="121" width="150" height="38" rx="10" />
          <rect x="1" y="181" width="150" height="38" rx="10" />
          <rect x="231" y="31" width="150" height="38" rx="10" />
          <rect x="231" y="151" width="150" height="38" rx="10" />
          <path
            d="M151 20H191V50H231M151 80H191V50M151 140H191V170H231M151 200H191V170"
          />
          <path d="M381 50H421V110H461M381 170H421V110" />
        </g>
        <rect
          x="461"
          y="91"
          width="148"
          height="38"
          rx="10"
          stroke="#f2a900"
          stroke-width="2"
        />
      </svg>
    </aside>

    <!-- Panel kanan -->
    <main class="flex flex-1 items-center justify-center p-6">
      <div class="w-full max-w-100">
        <h1 class="text-4xl font-extrabold">Masuk</h1>
        <p class="mt-2 text-[15px] text-muted">
          Gunakan akun yang dibuat oleh admin organisasi.
        </p>

        <p
          v-if="idleNotice"
          class="mt-6 rounded-[10px] bg-primary-tint px-4 py-3 text-sm text-primary"
          role="status"
        >
          Sesi berakhir karena tidak ada aktivitas. Silakan masuk lagi.
        </p>

        <form class="mt-10 space-y-5" novalidate @submit.prevent="submit">
          <BaseInput
            v-model="form.email"
            label="Email"
            type="email"
            placeholder="nama@kampus.ac.id"
            autocomplete="username"
            autofocus
            :error="errors.email"
            @input="errors.email = ''"
          />
          <BaseInput
            v-model="form.password"
            label="Kata sandi"
            :type="showPassword ? 'text' : 'password'"
            placeholder="Masukkan kata sandi"
            autocomplete="current-password"
            :error="errors.password"
            @input="errors.password = ''"
          >
            <template #suffix>
              <button
                type="button"
                class="flex size-9 items-center justify-center rounded-lg text-muted hover:bg-canvas"
                :aria-label="
                  showPassword
                    ? 'Sembunyikan kata sandi'
                    : 'Tampilkan kata sandi'
                "
                @click="showPassword = !showPassword"
              >
                <svg
                  width="20"
                  height="20"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                >
                  <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                  <circle cx="12" cy="12" r="3" />
                  <path v-if="showPassword" d="M4 4l16 16" />
                </svg>
              </button>
            </template>
          </BaseInput>

          <p
            v-if="message"
            class="rounded-[10px] bg-danger-tint px-4 py-3 text-sm text-danger"
            role="alert"
          >
            {{ message }}
          </p>

          <BaseButton
            type="submit"
            variant="primary"
            :loading="loading"
            class="h-12 w-full"
          >
            Masuk
          </BaseButton>
        </form>

        <p class="mt-8 text-[13px] text-muted">
          Belum punya akun? Hubungi admin organisasi.
        </p>
      </div>
    </main>
  </div>
</template>
