<script setup>
import { computed } from "vue";
import { useAuthStore } from "@/stores/auth";
import { useOrganizationStore } from "@/stores/organization";
import SidebarLink from "./SidebarLink.vue";

defineProps({ open: Boolean });
const emit = defineEmits(["close"]);

const auth = useAuthStore();
const organization = useOrganizationStore();

const mainMenu = [
  { label: "Dashboard", routeName: "dashboard", icon: "dashboard" },
  { label: "Events", routeName: "events", icon: "events" },
  { label: "Dokumen", routeName: "dokumen", icon: "dokumen" },
  { label: "Knowledge Base", routeName: "knowledge-base", icon: "kb" },
  { label: "Analytics", routeName: "analytics", icon: "analytics" },
  // Admin, atau ketua/koordinator di setidaknya satu event
  {
    label: "Sponsor",
    routeName: "sponsor",
    icon: "sponsor",
    managerOnly: true,
  },
];

const adminMenu = [
  { label: "Users", routeName: "users", icon: "users" },
  { label: "Organisasi", routeName: "organisasi", icon: "organisasi" },
  { label: "Logs", routeName: "logs", icon: "logs" },
];

const visibleMain = computed(() =>
  mainMenu.filter((item) => !item.managerOnly || auth.canManageAnywhere),
);
</script>

<template>
  <aside
    class="fixed inset-y-0 left-0 z-40 flex w-60 shrink-0 flex-col bg-sidebar transition-transform lg:static lg:translate-x-0"
    :class="open ? 'translate-x-0' : '-translate-x-full'"
  >
    <div class="flex items-center gap-3 px-6 pt-6 pb-8">
      <img
        v-if="organization.data?.logo_url"
        :src="organization.data.logo_url"
        alt="Logo organisasi"
        class="size-9 rounded-[10px] bg-white object-cover"
      />
      <svg v-else width="36" height="36" viewBox="0 0 36 36" aria-hidden="true">
        <rect width="36" height="36" rx="10" fill="#1b7f5c" />
        <path d="M9 18L18 9L27 18L18 27Z" fill="#f2a900" />
      </svg>
      <div class="min-w-0">
        <p class="text-base leading-tight font-extrabold text-white">Harsa</p>
        <p class="truncate text-xs font-medium text-sidebar-muted">
          {{ organization.data?.name || "Event Organizer" }}
        </p>
      </div>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 pb-6">
      <ul class="space-y-1">
        <SidebarLink
          v-for="item in visibleMain"
          :key="item.routeName"
          v-bind="{
            label: item.label,
            routeName: item.routeName,
            icon: item.icon,
          }"
          @navigate="emit('close')"
        />
      </ul>

      <template v-if="auth.isAdmin">
        <div class="mx-3 my-5 border-t border-white/10" />
        <p class="px-5 pb-2 text-xs font-semibold text-sidebar-muted">
          Administrasi
        </p>
        <ul class="space-y-1">
          <SidebarLink
            v-for="item in adminMenu"
            :key="item.routeName"
            v-bind="item"
            @navigate="emit('close')"
          />
        </ul>
      </template>
    </nav>
  </aside>
</template>
