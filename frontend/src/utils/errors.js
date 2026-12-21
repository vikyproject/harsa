// Pesan galat tunggal untuk ditampilkan ke pengguna
export function apiError(error, fallback = "Terjadi kesalahan. Coba lagi.") {
  if (!error.response) return "Tidak dapat terhubung ke server.";

  const data = error.response.data;
  if (data?.errors) {
    const first = Object.values(data.errors)[0];
    if (first?.length) return first[0];
  }
  return data?.message || fallback;
}

// Galat per kolom, untuk ditampilkan di bawah isian masing-masing: { email: '...', password: '...' }
export function fieldErrors(error) {
  const errors = error.response?.data?.errors ?? {};
  return Object.fromEntries(
    Object.entries(errors).map(([field, messages]) => [field, messages[0]]),
  );
}
