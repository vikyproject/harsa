<script setup>
import { computed } from "vue";
import AnswerInline from "@/components/knowledge/AnswerInline.vue";
import { parseAnswer } from "@/utils/answerFormat";

const props = defineProps({
  text: { type: String, default: "" },
  sourceCount: { type: Number, default: 0 },
  muted: Boolean,
});
const emit = defineEmits(["cite"]);

const blocks = computed(() => parseAnswer(props.text, props.sourceCount));
</script>

<template>
  <div
    class="space-y-3 text-[15px] leading-relaxed"
    :class="muted ? 'text-muted' : ''"
  >
    <template v-for="(block, index) in blocks" :key="index">
      <p v-if="block.type === 'p'" :class="block.bold ? 'font-bold' : ''">
        <AnswerInline :tokens="block.inline" @cite="emit('cite', $event)" />
      </p>
      <ul v-else-if="block.type === 'ul'" class="list-disc space-y-1.5 pl-5">
        <li v-for="(item, i) in block.items" :key="i">
          <AnswerInline :tokens="item" @cite="emit('cite', $event)" />
        </li>
      </ul>
      <ol v-else class="list-decimal space-y-1.5 pl-5">
        <li v-for="(item, i) in block.items" :key="i">
          <AnswerInline :tokens="item" @cite="emit('cite', $event)" />
        </li>
      </ol>
    </template>
  </div>
</template>
