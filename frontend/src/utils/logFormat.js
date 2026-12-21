// Warna label aksi (nama tone sama dengan BasePill)
export const ACTION_TONE = {
  created: "primary",
  updated: "soft",
  deleted: "danger",
  restored: "gold",
  approved: "primary",
  rejected: "danger",
  login: "soft",
  logout: "soft",
  login_failed: "danger",
  download: "gold",
  export: "gold",
  ai_analysis: "gold",
  index: "soft",
};

export const ROLE_LABEL = { admin: "Admin", anggota: "Anggota" };

export function actorName(log) {
  if (log.actor.is_guest) return "Tamu";
  if (log.actor.is_system) return "Sistem";

  return log.actor.name ?? `Pengguna #${log.actor.user_id}`;
}

export function actorSub(log) {
  if (log.actor.is_guest) return "Belum masuk";
  if (log.actor.is_system) return "Proses otomatis";

  return ROLE_LABEL[log.actor.role] ?? log.actor.role ?? "";
}

export function capitalize(text) {
  const value = String(text ?? "");

  return value.charAt(0).toUpperCase() + value.slice(1);
}

// Nilai pada rincian perubahan: kosong tampil "-", boolean tampil ya atau tidak
export function formatValue(value) {
  if (value === null || value === undefined || value === "") return "-";
  if (value === true) return "ya";
  if (value === false) return "tidak";

  return String(value);
}

// "Mozilla/5.0 (Windows NT 10.0 ...) Chrome/120" -> "Chrome di Windows"
export function describeAgent(agent) {
  const ua = String(agent ?? "");
  if (!ua) return "-";

  const browser = /Edg\//.test(ua)
    ? "Edge"
    : /OPR\//.test(ua)
      ? "Opera"
      : /Firefox\//.test(ua)
        ? "Firefox"
        : /Chrome\//.test(ua)
          ? "Chrome"
          : /Safari\//.test(ua)
            ? "Safari"
            : /PowerShell/i.test(ua)
              ? "PowerShell"
              : /curl/i.test(ua)
                ? "curl"
                : null;

  const system = /Windows/.test(ua)
    ? "Windows"
    : /Android/.test(ua)
      ? "Android"
      : /iPhone|iPad/.test(ua)
        ? "iOS"
        : /Mac OS X/.test(ua)
          ? "macOS"
          : /Linux/.test(ua)
            ? "Linux"
            : null;

  if (browser && system) return `${browser} di ${system}`;

  return browser ?? ua.slice(0, 60);
}

// Tanggal setempat "YYYY-MM-DD" (bukan UTC, supaya "hari ini" tidak bergeser)
export function localDate(date = new Date()) {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");

  return `${date.getFullYear()}-${month}-${day}`;
}
