import { ref } from "vue";
import { defineStore } from "pinia";

export const useToastStore = defineStore("toast", () => {
  const items = ref([]);
  let nextId = 1;

  function remove(id) {
    items.value = items.value.filter((item) => item.id !== id);
  }

  function push(message, tone, ms) {
    const id = nextId++;
    items.value.push({ id, message, tone });
    setTimeout(() => remove(id), ms);
  }

  return {
    items,
    remove,
    success: (message) => push(message, "success", 3500),
    error: (message) => push(message, "error", 5500),
  };
});
