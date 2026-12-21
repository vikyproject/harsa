<script setup>
import { ref, watch } from "vue";
import { knowledgeApi } from "@/api/knowledge";
import { apiError } from "@/utils/errors";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

const open = defineModel({ type: Boolean });
defineProps({
  count: { type: Number, default: 0 },
  resetTime: { type: String, default: "" },
});
const emit = defineEmits(["done"]);

const loading = ref(false);
const message = ref("");

watch(open, (isOpen) => {
  if (isOpen) message.value = "";
});

async function run() {
  message.value = "";
  loading.value = true;
  try {
    const result = await knowledgeApi.indexAll();
    emit("done", result.queued);
    open.value = false;
  } catch (error) {
    message.value = apiError(error);
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <BaseModal
    v-model="open"
    title="Indeks semua dokumen yang belum?"
    width="max-w-[560px]"
  >
    <div class="space-y-4 text-sm leading-relaxed text-muted">
      <p>
        <strong class="text-ink">{{ count }} dokumen</strong> yang belum atau
        gagal diindeks akan diantrekan. Dokumen yang ditandai Rahasia dilewati.
      </p>
      <ul class="list-disc space-y-1.5 pl-5">
        <li>
          Isi dokumen dikirim ke
          <strong class="text-ink">Google Gemini</strong>. Pada kuota gratis,
          Google dapat memakai isi yang dikirim untuk mengembangkan produknya.
          Tandai Rahasia dulu untuk dokumen yang sensitif.
        </li>
        <li>
          Ada batas harian pengiriman potongan teks. Dokumen yang tebal dapat
          menghabiskan sebagian besar jatah, dan sisanya menunggu otomatis lalu
          dilanjutkan setelah kuota direset<template v-if="resetTime">
            (sekitar pukul {{ resetTime }} WIB)</template
          >.
        </li>
        <li>
          Prosesnya berjalan di latar belakang. Status di tabel diperbarui
          sendiri.
        </li>
      </ul>

      <p
        v-if="message"
        class="rounded-[10px] bg-danger-tint px-4 py-3 text-danger"
        role="alert"
      >
        {{ message }}
      </p>
    </div>

    <template #footer>
      <BaseButton @click="open = false">Batal</BaseButton>
      <BaseButton variant="primary" :loading="loading" @click="run"
        >Antrekan {{ count }} dokumen</BaseButton
      >
    </template>
  </BaseModal>
</template>
