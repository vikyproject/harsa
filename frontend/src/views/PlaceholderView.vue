<script setup>
import { useRoute } from "vue-router";

const route = useRoute();
</script>

<template>
  <div>
    <h1 class="text-3xl font-extrabold">{{ route.meta.title }}</h1>
    <p class="mt-2 text-muted">Halaman ini dikerjakan di tahap berikutnya.</p>
  </div>
</template>
