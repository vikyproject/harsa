import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import PlaceholderView from "@/views/PlaceholderView.vue";
import EventTabPlaceholder from "@/views/event/EventTabPlaceholder.vue";

const routes = [
  {
    path: "/login",
    name: "login",
    component: () => import("@/views/LoginView.vue"),
    meta: { guest: true, title: "Masuk" },
  },
  {
    path: "/",
    component: () => import("@/layouts/AppLayout.vue"),
    meta: { requiresAuth: true },
    children: [
      { path: "", redirect: { name: "dashboard" } },
      {
        path: "dashboard",
        name: "dashboard",
        component: () => import("@/views/DashboardView.vue"),
        meta: { title: "Dashboard" },
      },
      {
        path: "events",
        name: "events",
        component: () => import("@/views/EventsView.vue"),
        meta: { title: "Events" },
      },
      {
        path: "events/:id",
        component: () => import("@/views/EventDetailView.vue"),
        props: true,
        children: [
          {
            path: "",
            name: "event-detail",
            component: () => import("@/views/event/EventOverviewTab.vue"),
            meta: { title: "Ringkasan event" },
          },
          {
            path: "panitia",
            name: "event-panitia",
            component: () => import("@/views/event/EventCommitteeTab.vue"),
            meta: { title: "Panitia" },
          },
          {
            path: "sponsorship",
            name: "event-sponsorship",
            component: () => import("@/views/event/EventSponsorshipTab.vue"),
            meta: { title: "Sponsorship" },
          },
          {
            path: "financial",
            name: "event-financial",
            component: () => import("@/views/event/EventFinancialTab.vue"),
            meta: { title: "Financial" },
          },
          {
            path: "tournament",
            name: "event-tournament",
            component: () => import("@/views/event/EventTournamentTab.vue"),
            meta: { title: "Tournament" },
          },
          {
            path: "dokumen",
            name: "event-dokumen",
            component: () => import("@/views/event/EventDocumentsTab.vue"),
            meta: { title: "Dokumen" },
          },
          {
            path: "risiko",
            name: "event-risiko",
            component: () => import("@/views/event/EventRisksTab.vue"),
            meta: { title: "Risiko" },
          },
          {
            path: "analytics",
            name: "event-analytics",
            component: () => import("@/views/event/EventAnalyticsTab.vue"),
            meta: { title: "Analytics" },
          },
        ],
      },
      {
        path: "dokumen",
        name: "dokumen",
        component: () => import("@/views/DocumentsView.vue"),
        meta: { title: "Dokumen" },
      },
      {
        path: "knowledge-base",
        name: "knowledge-base",
        component: () => import("@/views/KnowledgeBaseView.vue"),
        meta: { title: "Knowledge Base" },
      },
      {
        path: "analytics",
        name: "analytics",
        component: () => import("@/views/AnalyticsView.vue"),
        meta: { title: "Analytics" },
      },
      {
        path: "sponsor",
        name: "sponsor",
        component: () => import("@/views/SponsorsView.vue"),
        meta: { title: "Sponsor", manager: true },
      },
      {
        path: "users",
        name: "users",
        component: () => import("@/views/UsersView.vue"),
        meta: { title: "Users", admin: true },
      },
      {
        path: "organisasi",
        name: "organisasi",
        component: () => import("@/views/OrganisasiView.vue"),
        meta: { title: "Organisasi", admin: true },
      },
      {
        path: "logs",
        name: "logs",
        component: () => import("@/views/LogsView.vue"),
        meta: { title: "Logs", admin: true },
      },
    ],
  },
  { path: "/:pathMatch(.*)*", redirect: "/" },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

router.beforeEach(async (to) => {
  const auth = useAuthStore();

  // Setelah halaman dimuat ulang, token masih ada tetapi data pengguna belum: pulihkan dulu
  if (auth.token && !auth.user) {
    try {
      await auth.fetchMe();
    } catch {
      auth.clear();
    }
  }

  if (to.meta.requiresAuth && !auth.isLoggedIn) {
    return { name: "login", query: { redirect: to.fullPath } };
  }
  if (to.meta.guest && auth.isLoggedIn) {
    return { name: "dashboard" };
  }
  if (to.meta.admin && !auth.isAdmin) {
    return { name: "dashboard" };
  }
  if (to.meta.manager && !auth.canManageAnywhere) {
    return { name: "dashboard" };
  }
});

router.afterEach((to) => {
  document.title = to.meta.title
    ? `${to.meta.title} | Harsa`
    : "Harsa Event Organizer";
});

export default router;
