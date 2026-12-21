<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import BaseAvatar from "@/components/ui/BaseAvatar.vue";
import GlobalSearch from "@/components/layout/GlobalSearch.vue";
import NotificationBell from "@/components/layout/NotificationBell.vue";

const emit = defineEmits(["toggle-menu"]);

const auth = useAuthStore();
const router = useRouter();

const menuOpen = ref(false);
const root = ref(null);

const roleLabel = computed(() =>
  auth.isAdmin ? "Admin organisasi" : "Anggota",
);

function closeOnOutsideClick(event) {
  if (root.value && !root.value.contains(event.target)) menuOpen.value = false;
}

onMounted(() => document.addEventListener("mousedown", closeOnOutsideClick));
onUnmounted(() =>
  document.removeEventListener("mousedown", closeOnOutsideClick),
);

async function logout() {
  menuOpen.value = false;
  await auth.logout();
  router.push({ name: "login" });
}
</script>

<template>
  <header
    class="flex h-18 shrink-0 items-center gap-4 border-b border-line bg-surface px-6 lg:px-8"
  >
    <button
      type="button"
      class="flex size-10 items-center justify-center rounded-[10px] text-muted hover:bg-canvas lg:hidden"
      aria-label="Buka menu"
      @click="emit('toggle-menu')"
    >
      <svg
        width="22"
        height="22"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
      >
        <path d="M4 6h16M4 12h16M4 18h16" />
      </svg>
    </button>

    <div class="relative hidden w-full max-w-90 sm:block">
      <svg
        class="absolute top-1/2 left-3.5 -translate-y-1/2 text-faint"
        width="18"
        height="18"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
      >
        <circle cx="11" cy="11" r="6.5" />
        <path d="M16 16l4.5 4.5" />
      </svg>
      <GlobalSearch />
    </div>

    <div class="ml-auto flex items-center gap-3">
      <NotificationBell />

      <div ref="root" class="relative">
        <button
          type="button"
          class="flex items-center gap-3 rounded-[10px] p-1 pr-2 text-left hover:bg-canvas"
          aria-haspopup="menu"
          :aria-expanded="menuOpen"
          @click="menuOpen = !menuOpen"
        >
          <BaseAvatar :name="auth.user?.name" :size="36" />
          <span class="hidden leading-tight sm:block">
            <span class="block text-sm font-bold">{{ auth.user?.name }}</span>
            <span class="block text-xs text-muted">{{ roleLabel }}</span>
          </span>
        </button>

        <div
          v-if="menuOpen"
          class="absolute right-0 z-20 mt-2 w-48 rounded-xl border border-line bg-surface p-1.5 shadow-sm"
          role="menu"
        >
          <p class="truncate px-3 py-2 text-xs text-muted">
            {{ auth.user?.email }}
          </p>
          <button
            type="button"
            class="w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-danger hover:bg-danger-tint"
            role="menuitem"
            @click="logout"
          >
            Keluar
          </button>
        </div>
      </div>
    </div>
  </header>
</template>
