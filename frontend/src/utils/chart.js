import { formatRupiah } from "@/utils/format";

// Warna tema dengan nilai cadangan, supaya grafik tidak bergantung pada variabel CSS Tailwind
export const C = {
  primary: "var(--color-primary, #1b7f5c)",
  primaryDark: "var(--color-primary-dark, #14513f)",
  primaryTint: "var(--color-primary-tint, #e3f2ec)",
  sage: "var(--color-sage, #9db8ac)",
  gold: "var(--color-gold, #f2a900)",
  warn: "var(--color-warn, #c97a00)",
  danger: "var(--color-danger, #c8372d)",
  ink: "var(--color-ink, #14231d)",
  muted: "var(--color-muted, #5a6b63)",
  faint: "var(--color-faint, #8a9890)",
  line: "var(--color-line, #e1e6e3)",
  field: "var(--color-field, #c7d0cb)",
  canvas: "var(--color-canvas, #f3f5f4)",
  surface: "var(--color-surface, #ffffff)",
};

export const rupiah = formatRupiah;

const MONTHS = [
  "Jan",
  "Feb",
  "Mar",
  "Apr",
  "Mei",
  "Jun",
  "Jul",
  "Agu",
  "Sep",
  "Okt",
  "Nov",
  "Des",
];

function oneDecimal(value) {
  return value.toFixed(1).replace(".", ",").replace(/,0$/, "");
}

// 21000000 -> "Rp 21 jt", 1200000000 -> "Rp 1,2 M"
export function compactRupiah(value) {
  const number = Number(value);
  if (!Number.isFinite(number)) return "Rp 0";

  const sign = number < 0 ? "-" : "";
  const abs = Math.abs(number);

  if (abs >= 1e12) return `${sign}Rp ${oneDecimal(abs / 1e12)} T`;
  if (abs >= 1e9) return `${sign}Rp ${oneDecimal(abs / 1e9)} M`;
  if (abs >= 1e6) return `${sign}Rp ${oneDecimal(abs / 1e6)} jt`;
  if (abs >= 1e3) return `${sign}Rp ${oneDecimal(abs / 1e3)} rb`;
  return `${sign}Rp ${Math.round(abs)}`;
}

/**
 * Skala sumbu Y dengan batas dan kelipatan yang rapi. Nol selalu termasuk, nilai negatif didukung.
 * @returns {{ min: number, max: number, ticks: number[] }}
 */
export function niceScale(min, max, target = 4) {
  const lo = Math.min(0, min);
  let hi = Math.max(0, max);
  if (hi === lo) hi = lo + 1;

  const rawStep = (hi - lo) / target;
  const magnitude = 10 ** Math.floor(Math.log10(rawStep));
  const residual = rawStep / magnitude;
  const factor = residual <= 1 ? 1 : residual <= 2 ? 2 : residual <= 5 ? 5 : 10;
  const step = factor * magnitude;

  const niceMin = Math.floor(lo / step) * step;
  const niceMax = Math.ceil(hi / step) * step;
  const count = Math.round((niceMax - niceMin) / step);

  return {
    min: niceMin,
    max: niceMax,
    ticks: Array.from({ length: count + 1 }, (_, i) => niceMin + i * step),
  };
}

export function truncate(text, maxChars) {
  const value = String(text ?? "");
  if (maxChars < 2) return "";

  return value.length <= maxChars
    ? value
    : `${value.slice(0, Math.max(1, maxChars - 1))}\u2026`;
}

// "2026-10" -> "Okt"
export function monthShort(ym) {
  return MONTHS[Number(String(ym).slice(5, 7)) - 1] ?? ym;
}

// "2026-10" -> "Okt 2026"
export function monthLong(ym) {
  return `${monthShort(ym)} ${String(ym).slice(0, 4)}`;
}

// "2026-10-12" -> "12 Okt"
export function weekShort(date) {
  const [, month, day] = String(date).split("-").map(Number);
  return `${day} ${MONTHS[month - 1]}`;
}

// "2026-10-12" -> "Minggu 12 Okt 2026"
export function weekLong(date) {
  return `Minggu ${weekShort(date)} ${String(date).slice(0, 4)}`;
}
