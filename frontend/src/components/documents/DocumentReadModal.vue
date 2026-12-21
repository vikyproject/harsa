<script setup>
import { ref, watch } from "vue";
import { documentsApi } from "@/api/documents";
import { apiError } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
const props = defineProps({
  document: { type: Object, default: null },
});

const detail = ref(null);
const loading = ref(false);
const error = ref("");

watch(open, async (isOpen) => {
  if (!isOpen || !props.document) return;
  detail.value = null;
  error.value = "";
  loading.value = true;
  try {
    detail.value = await documentsApi.get(props.document.document_id);
  } catch (e) {
    error.value = apiError(e);
  } finally {
    loading.value = false;
  }
});
</script>

<template>
  <BaseModal
    v-model="open"
    :title="document?.title || 'Materi'"
    :subtitle="document?.category"
    width="max-w-[720px]"
  >
    <p v-if="loading" class="py-6 text-center text-sm text-muted">Memuat...</p>
    <p v-else-if="error" class="py-6 text-center text-sm text-danger">
      {{ error }}
    </p>
    <template v-else-if="detail">
      <p v-if="detail.description" class="mb-4 text-sm text-muted">
        {{ detail.description }}
      </p>
      <div
        class="rounded-xl bg-canvas p-5 text-[15px] leading-relaxed whitespace-pre-line"
      >
        {{ detail.content_text }}
      </div>
    </template>

    <template #footer>
      <BaseButton @click="open = false">Tutup</BaseButton>
    </template>
  </BaseModal>
</template>
