<script setup>
import NavIcon from "./NavIcon.vue";

defineProps({
  label: { type: String, required: true },
  routeName: { type: String, required: true },
  icon: { type: String, required: true },
});
const emit = defineEmits(["navigate"]);
</script>

<template>
  <RouterLink
    :to="{ name: routeName }"
    custom
    v-slot="{ href, navigate, isActive }"
  >
    <li class="relative">
      <span
        v-if="isActive"
        class="absolute top-1/2 -left-3 h-5 w-1 -translate-y-1/2 rounded-r bg-gold"
      />
      <a
        :href="href"
        class="flex h-10 items-center gap-3 rounded-[10px] px-5 text-sm transition"
        :class="
          isActive
            ? 'bg-sidebar-active font-bold text-white'
            : 'text-sidebar-text hover:bg-white/5'
        "
        @click="
          (event) => {
            navigate(event);
            emit('navigate');
          }
        "
      >
        <NavIcon
          :name="icon"
          :class="isActive ? 'text-white' : 'text-sidebar-muted'"
        />
        {{ label }}
      </a>
    </li>
  </RouterLink>
</template>
