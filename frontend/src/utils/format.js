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

function parse(iso) {
  const [y, m, d] = iso.split("-").map(Number);
  return { y, m, d };
}

// "2026-10-16" -> "16 Okt 2026"
export function formatDate(iso) {
  if (!iso) return "";
  const { y, m, d } = parse(iso);
  return `${d} ${MONTHS[m - 1]} ${y}`;
}

// "2026-10-18", "2026-10-20" -> "18-20 Okt 2026"
export function formatDateRange(startIso, endIso) {
  if (!startIso) return "";
  const s = parse(startIso);
  const e = endIso ? parse(endIso) : s;

  if (s.y === e.y && s.m === e.m && s.d === e.d)
    return `${s.d} ${MONTHS[s.m - 1]} ${s.y}`;
  if (s.y === e.y && s.m === e.m)
    return `${s.d}-${e.d} ${MONTHS[s.m - 1]} ${s.y}`;
  if (s.y === e.y)
    return `${s.d} ${MONTHS[s.m - 1]} - ${e.d} ${MONTHS[e.m - 1]} ${s.y}`;
  return `${s.d} ${MONTHS[s.m - 1]} ${s.y} - ${e.d} ${MONTHS[e.m - 1]} ${e.y}`;
}

// Waktu lengkap dari server (ISO 8601), ditampilkan dalam zona waktu Jakarta
export function formatDateTime(iso) {
  if (!iso) return "";
  return new Date(iso).toLocaleString("id-ID", {
    timeZone: "Asia/Jakarta",
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

// Jumlah hari, termasuk hari pertama dan terakhir
export function durationDays(startIso, endIso) {
  const s = parse(startIso);
  const e = parse(endIso);
  return (
    Math.round(
      (Date.UTC(e.y, e.m - 1, e.d) - Date.UTC(s.y, s.m - 1, s.d)) / 86400000,
    ) + 1
  );
}

const rupiahFormatter = new Intl.NumberFormat("id-ID", {
  maximumFractionDigits: 0,
});

// "8000000.00" atau 8000000 -> "Rp 8.000.000"
export function formatRupiah(value) {
  const number = Number(value ?? 0);
  return "Rp " + rupiahFormatter.format(Number.isFinite(number) ? number : 0);
}

export const STATUS_META = {
  draft: { label: "Draft", tone: "soft" },
  berjalan: { label: "Berjalan", tone: "gold" },
  selesai: { label: "Selesai", tone: "primary" },
  dibatalkan: { label: "Dibatalkan", tone: "danger" },
};

export const POSITION_LABELS = {
  ketua: "Ketua",
  koordinator: "Koordinator",
  sekretaris: "Sekretaris",
  bendahara: "Bendahara",
  anggota: "Anggota",
};

// Urutan kolom di papan sponsorship
export const SPONSORSHIP_STATUS = [
  { value: "prospek", label: "Prospek" },
  { value: "dihubungi", label: "Dihubungi" },
  { value: "deal", label: "Deal" },
  { value: "ditolak", label: "Ditolak" },
];

export const TRANSACTION_STATUS = {
  menunggu: { label: "Menunggu", tone: "warn" },
  disetujui: { label: "Disetujui", tone: "primary" },
  ditolak: { label: "Ditolak", tone: "danger" },
};

export const TRANSACTION_TYPE = {
  pemasukan: "Pemasukan",
  pengeluaran: "Pengeluaran",
};
// 1536 -> "1,5 KB"
export function formatFileSize(bytes) {
  const size = Number(bytes);
  if (!Number.isFinite(size) || size <= 0) return "0 B";
  if (size < 1024) return `${size} B`;
  if (size < 1024 * 1024)
    return `${(size / 1024).toFixed(1).replace(".", ",")} KB`;
  return `${(size / (1024 * 1024)).toFixed(1).replace(".", ",")} MB`;
}

export const DOCUMENT_ACCESS = {
  semua_pengguna: "Semua pengguna",
  panitia_event: "Panitia event",
  pengurus: "Pengurus",
};

export const INDEX_STATUS = {
  belum: { label: "Belum", tone: "soft" },
  antre: { label: "Antre", tone: "warn" },
  terindeks: { label: "Terindeks", tone: "primary" },
  gagal: { label: "Gagal", tone: "danger" },
  dikecualikan: { label: "Dikecualikan", tone: "soft" },
};
// Tingkat risiko dari skor. Aturannya sama dengan server: 15 ke atas tinggi, 8 sampai 14 sedang.
export function riskLevel(score) {
  if (score >= 15) return "tinggi";
  if (score >= 8) return "sedang";
  return "rendah";
}

export const RISK_LEVEL = {
  tinggi: { label: "Tinggi", tone: "danger" },
  sedang: { label: "Sedang", tone: "warn" },
  rendah: { label: "Rendah", tone: "soft" },
};

export const RISK_STATUS = {
  terbuka: { label: "Terbuka", tone: "gold" },
  dimitigasi: { label: "Dimitigasi", tone: "primary" },
  ditutup: { label: "Ditutup", tone: "soft" },
};

// Keterangan skala 1 sampai 5
export const RISK_SCALE = {
  likelihood: ["Sangat jarang", "Jarang", "Mungkin", "Sering", "Hampir pasti"],
  impact: ["Sangat kecil", "Kecil", "Sedang", "Besar", "Sangat besar"],
};
// "2026-10-19T14:30" (waktu setempat, tanpa zona) -> "19 Okt 2026, 14:30"
export function formatLocalDateTime(value) {
  if (!value) return "";
  const [date, time] = value.split("T");
  return `${formatDate(date)}${time ? `, ${time}` : ""}`;
}

export const TOURNAMENT_STATUS = {
  persiapan: { label: "Persiapan", tone: "soft" },
  berjalan: { label: "Berjalan", tone: "gold" },
  selesai: { label: "Selesai", tone: "primary" },
};

// Selisih hari dari hari ini (waktu setempat) ke sebuah tanggal "YYYY-MM-DD" atau "YYYY-MM-DDTHH:MM"
export function daysUntil(value) {
  const [y, m, d] = String(value).slice(0, 10).split("-").map(Number);
  const now = new Date();
  const today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());

  return Math.round((Date.UTC(y, m - 1, d) - today) / 86400000);
}

// "Hari ini", "Besok", atau "N hari lagi"
export function relativeDay(value) {
  const days = daysUntil(value);

  if (days < 0) return "Berlangsung";
  if (days === 0) return "Hari ini";
  if (days === 1) return "Besok";

  return `${days} hari lagi`;
}

// 66.7 -> "66,7%"; null -> "-"
export function formatPercent(value) {
  return value === null || value === undefined
    ? "-"
    : `${String(value).replace(".", ",")}%`;
}
