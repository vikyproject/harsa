import { createApp } from "vue";
import { createPinia } from "pinia";
import App from "./App.vue";
import router from "./router";
import { setUnauthorizedHandler } from "./api/client";
import { useAuthStore } from "./stores/auth";
import "./style.css";

const app = createApp(App);
app.use(createPinia());
app.use(router);

// Jika server menjawab 401, bersihkan sesi dan kembali ke halaman login
const auth = useAuthStore();
setUnauthorizedHandler(() => {
  auth.clear();
  router.push({ name: "login" });
});

app.mount("#app");
