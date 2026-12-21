// Proxy Gemini API lewat Vercel (region US) supaya free tier tidak diblokir
// karena server backend berada di Prancis.
//
// Backend memanggil: https://<project>.vercel.app/api/gemini/<SECRET>/v1beta/...
// Rewrite di vercel.json mengubahnya menjadi: /api/gemini?secret=<SECRET>&path=v1beta/...
// Fungsi ini meneruskan ke: https://generativelanguage.googleapis.com/v1beta/...

export const config = {
  regions: ["iad1"], // US East
  maxDuration: 60,
};

export default async function handler(req, res) {
  const secret = process.env.GEMINI_PROXY_SECRET;
  if (!secret) {
    res.status(500).json({ error: "GEMINI_PROXY_SECRET belum diset di Vercel" });
    return;
  }

  // Rewrite mengirim seluruh path setelah /api/gemini/ ke ?path=
  let raw = req.query.path ?? "";
  if (Array.isArray(raw)) raw = raw.join("/");
  raw = String(raw).replace(/^\/+/, "");

  const slash = raw.indexOf("/");
  const provided = slash === -1 ? raw : raw.slice(0, slash);
  const rest = slash === -1 ? "" : raw.slice(slash + 1);

  if (provided !== secret) {
    res.status(404).json({ error: "Not found" });
    return;
  }

  const upstreamPath = rest ? `/${rest}` : "/";

  // Teruskan query string lain (mis. pageSize / pageToken untuk daftar model)
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(req.query)) {
    if (key === "path") continue;
    if (Array.isArray(value)) {
      value.forEach((v) => params.append(key, v));
    } else if (value !== undefined) {
      params.append(key, value);
    }
  }
  const query = params.toString();
  const target = `https://generativelanguage.googleapis.com${upstreamPath}${query ? `?${query}` : ""}`;

  const headers = { "content-type": "application/json" };
  // Utamakan key dari environment Vercel; fallback ke header dari backend.
  const key = process.env.GEMINI_API_KEY || req.headers["x-goog-api-key"];
  if (key) headers["x-goog-api-key"] = key;

  const init = { method: req.method, headers };
  if (req.method !== "GET" && req.method !== "HEAD") {
    init.body = typeof req.body === "string" ? req.body : JSON.stringify(req.body ?? {});
  }

  try {
    const upstream = await fetch(target, init);
    const text = await upstream.text();
    res.status(upstream.status);
    res.setHeader(
      "content-type",
      upstream.headers.get("content-type") || "application/json",
    );
    res.send(text);
  } catch (error) {
    res.status(502).json({
      error: "Proxy gagal menghubungi Gemini",
      detail: String(error),
    });
  }
}
