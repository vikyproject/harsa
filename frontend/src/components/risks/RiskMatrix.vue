<script setup>
import { computed } from "vue";
import { RISK_SCALE, riskLevel } from "@/utils/format";

const props = defineProps({
  matrix: { type: Array, default: () => [] }, // 25 sel dari server
  selected: { type: Object, default: null }, // { likelihood, impact } atau null
});
const emit = defineEmits(["select"]);

// Kelas ditulis lengkap agar terbaca oleh Tailwind
const CELL = {
  tinggi: "bg-danger-tint text-danger",
  sedang: "bg-warn-tint text-warn",
  rendah: "bg-soft text-muted",
};

const rows = computed(() =>
  [5, 4, 3, 2, 1].map((likelihood) => ({
    likelihood,
    cells: [1, 2, 3, 4, 5].map(
      (impact) =>
        props.matrix.find(
          (cell) => cell.likelihood === likelihood && cell.impact === impact,
        ) ?? {
          likelihood,
          impact,
          score: likelihood * impact,
          level: riskLevel(likelihood * impact),
          count: 0,
        },
    ),
  })),
);

function isSelected(cell) {
  return (
    props.selected?.likelihood === cell.likelihood &&
    props.selected?.impact === cell.impact
  );
}

function describe(cell) {
  const total =
    cell.count === 0 ? "tidak ada risiko aktif" : `${cell.count} risiko aktif`;
  return `Kemungkinan ${cell.likelihood} x Dampak ${cell.impact} = skor ${cell.score}, ${total}`;
}
</script>

<template>
  <div>
    <div class="grid grid-cols-[auto_1fr] gap-x-3">
      <!-- Sumbu kemungkinan (vertikal) -->
      <div class="flex items-center">
        <span
          class="text-xs font-bold tracking-wide text-muted [writing-mode:vertical-rl] rotate-180"
          >Kemungkinan</span
        >
      </div>

      <div>
        <div class="space-y-1.5">
          <div
            v-for="row in rows"
            :key="row.likelihood"
            class="grid grid-cols-[1.25rem_repeat(5,minmax(0,1fr))] items-center gap-1.5"
          >
            <span
              class="text-center text-xs font-bold text-muted"
              :title="RISK_SCALE.likelihood[row.likelihood - 1]"
            >
              {{ row.likelihood }}
            </span>
            <button
              v-for="cell in row.cells"
              :key="cell.impact"
              type="button"
              class="flex aspect-5/4 items-center justify-center rounded-lg text-lg font-extrabold transition hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-ink"
              :class="[
                CELL[cell.level],
                isSelected(cell) ? 'ring-2 ring-ink' : '',
              ]"
              :title="describe(cell)"
              :aria-label="describe(cell)"
              :aria-pressed="isSelected(cell)"
              @click="emit('select', cell)"
            >
              <span v-if="cell.count > 0">{{ cell.count }}</span>
              <span v-else class="text-[11px] font-semibold opacity-40">{{
                cell.score
              }}</span>
            </button>
          </div>
        </div>

        <!-- Sumbu dampak (horizontal) -->
        <div
          class="mt-2 grid grid-cols-[1.25rem_repeat(5,minmax(0,1fr))] gap-1.5"
        >
          <span />
          <span
            v-for="impact in 5"
            :key="impact"
            class="text-center text-xs font-bold text-muted"
            :title="RISK_SCALE.impact[impact - 1]"
          >
            {{ impact }}
          </span>
        </div>
        <p class="mt-1 text-center text-xs font-bold tracking-wide text-muted">
          Dampak
        </p>
      </div>
    </div>

    <div
      class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted"
    >
      <span class="flex items-center gap-2"
        ><span class="size-3 rounded bg-danger-tint ring-1 ring-danger/30" />
        Tinggi (15 ke atas)</span
      >
      <span class="flex items-center gap-2"
        ><span class="size-3 rounded bg-warn-tint ring-1 ring-warn/30" /> Sedang
        (8 sampai 14)</span
      >
      <span class="flex items-center gap-2"
        ><span class="size-3 rounded bg-soft ring-1 ring-line" /> Rendah (7 ke
        bawah)</span
      >
    </div>
    <p class="mt-2 text-xs text-faint">
      Klik sebuah sel untuk menyaring daftar. Risiko berstatus Ditutup tidak
      dihitung.
    </p>
  </div>
</template>
