<script setup>
import { onMounted, ref } from "vue";
import { useOrganizationStore } from "@/stores/organization";
import { useIdleLogout } from "@/composables/useIdleLogout";
import AppSidebar from "@/components/layout/AppSidebar.vue";
import AppTopbar from "@/components/layout/AppTopbar.vue";
import IdleWarningModal from "@/components/ui/IdleWarningModal.vue";
import ToastHost from "@/components/ui/ToastHost.vue";

const sidebarOpen = ref(false);
const organization = useOrganizationStore();
const { warningOpen, secondsLeft, stayLoggedIn, logoutNow } = useIdleLogout();

onMounted(() => organization.fetch());
</script>

<template>
  <div class="relative flex h-screen overflow-hidden">
    <AppSidebar :open="sidebarOpen" @close="sidebarOpen = false" />

    <!-- Latar redup saat sidebar dibuka di layar kecil -->
    <div
      v-if="sidebarOpen"
      class="fixed inset-0 z-30 bg-sidebar/55 lg:hidden"
      @click="sidebarOpen = false"
    />

    <div class="flex min-w-0 flex-1 flex-col">
      <AppTopbar @toggle-menu="sidebarOpen = !sidebarOpen" />
      <!-- "relative" penting: elemen tersembunyi untuk pembaca layar (sr-only) harus ikut tergulir dan terpotong di area ini -->
      <main class="relative flex-1 overflow-y-auto px-6 py-8 lg:px-8">
        <RouterView />
      </main>
    </div>

    <ToastHost />
    <IdleWarningModal
      :open="warningOpen"
      :seconds-left="secondsLeft"
      @stay="stayLoggedIn"
      @logout="logoutNow()"
    />
  </div>
</template>
