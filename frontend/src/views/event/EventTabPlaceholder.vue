<script setup>
import { useRoute } from "vue-router";
import BaseCard from "@/components/ui/BaseCard.vue";

const route = useRoute();
</script>

<template>
  <BaseCard>
    <h2 class="text-base font-extrabold">{{ route.meta.title }}</h2>
    <p class="mt-2 text-sm text-muted">
      Tab ini dikerjakan di
      <strong class="text-ink">{{ route.meta.stage }}</strong
      >.
    </p>
  </BaseCard>
</template>
