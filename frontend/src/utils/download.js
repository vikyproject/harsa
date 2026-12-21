import { api } from "@/api/client";

// Pesan galat dari respons yang berupa blob (server mengirim JSON, tetapi diminta sebagai blob)
async function messageFrom(error) {
  if (!error.response) return "Tidak dapat terhubung ke server.";

  const data = error.response.data;
  if (data instanceof Blob) {
    try {
      const json = JSON.parse(await data.text());
      return json.message || "Berkas tidak dapat diunduh.";
    } catch {
      return "Berkas tidak dapat diunduh.";
    }
  }
  return data?.message || "Berkas tidak dapat diunduh.";
}

// Nama berkas dari header Content-Disposition, dipakai bila nama tidak diberikan
function nameFromHeader(headers) {
  const value = headers?.["content-disposition"] ?? "";

  const encoded = value.match(/filename\*=(?:UTF-8|utf-8)''([^;]+)/i);
  if (encoded) {
    try {
      return decodeURIComponent(encoded[1]);
    } catch {
      // lanjut ke bentuk biasa
    }
  }

  const plain = value.match(/filename="?([^";]+)"?/i);
  return plain ? plain[1] : null;
}

/** Mengunduh berkas lewat permintaan berotentikasi, lalu menyimpannya dengan nama aslinya. */
export async function downloadFile(url, fileName) {
  let response;
  try {
    response = await api.get(url, { responseType: "blob" });
  } catch (error) {
    throw new Error(await messageFrom(error));
  }

  const objectUrl = URL.createObjectURL(response.data);
  const link = document.createElement("a");
  link.href = objectUrl;
  link.download = fileName || nameFromHeader(response.headers) || "berkas";
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(objectUrl), 10000);
}
