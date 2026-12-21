// Kunci localStorage untuk idle logout, dipakai bersama oleh store auth dan composable.
export const IDLE_ACTIVITY_KEY = "harsa_last_activity";
export const IDLE_LOGOUT_KEY = "harsa_idle_logout";

export function markIdleActivity(at = Date.now()) {
  try {
    localStorage.setItem(IDLE_ACTIVITY_KEY, String(at));
  } catch {
    // localStorage bisa tidak tersedia; timer tetap berjalan di memori.
  }
}

export function readIdleActivity() {
  try {
    const value = Number(localStorage.getItem(IDLE_ACTIVITY_KEY));
    return Number.isFinite(value) && value > 0 ? value : null;
  } catch {
    return null;
  }
}

export function clearIdleActivity() {
  try {
    localStorage.removeItem(IDLE_ACTIVITY_KEY);
  } catch {
    // abaikan
  }
}

export function broadcastIdleLogout(at = Date.now()) {
  try {
    localStorage.setItem(IDLE_LOGOUT_KEY, String(at));
  } catch {
    // abaikan
  }
}
