// Mengubah teks jawaban model menjadi blok yang aman dirender tanpa v-html.
//   blok:   { type: 'p', bold?: true, inline: [...] } | { type: 'ul' | 'ol', items: [inline[], ...] }
//   inline: { type: 'text', text } | { type: 'bold', text } | { type: 'cite', numbers: [1, 2] }

const BULLET = /^\s*[-*\u2022]\s+(.*)$/;
const ORDERED = /^\s*\d+[.)]\s+(.*)$/;
const HEADING = /^\s*#{1,6}\s+(.*)$/;

// Rujukan sumber: [1], [1, 3], [Kutipan 2], atau [Sumber 1]
const WORD = "(?:(?:kutipan|sumber)\\s*)?";
const CITE = `\\[${WORD}\\d+(?:\\s*[,;]\\s*${WORD}\\d+)*\\]`;
const INLINE = new RegExp(`(\\*\\*[^*\\n]+\\*\\*|${CITE})`, "gi");

export function parseInline(text, maxCite) {
  const tokens = [];
  let last = 0;
  let match;

  INLINE.lastIndex = 0;
  while ((match = INLINE.exec(text)) !== null) {
    if (match.index > last)
      tokens.push({ type: "text", text: text.slice(last, match.index) });

    const raw = match[0];
    if (raw.startsWith("**")) {
      tokens.push({ type: "bold", text: raw.slice(2, -2) });
    } else {
      // Nomor di luar jumlah sumber dibuang, jadi tidak ada penanda palsu
      const numbers = (raw.match(/\d+/g) ?? [])
        .map(Number)
        .filter((number) => number >= 1 && number <= maxCite);
      tokens.push(
        numbers.length
          ? { type: "cite", numbers }
          : { type: "text", text: raw },
      );
    }
    last = match.index + raw.length;
  }

  if (last < text.length) tokens.push({ type: "text", text: text.slice(last) });
  return tokens;
}

export function parseAnswer(text, maxCite) {
  const blocks = [];
  let list = null; // daftar yang sedang disusun

  for (const rawLine of String(text ?? "")
    .replace(/\r\n?/g, "\n")
    .split("\n")) {
    const line = rawLine.trimEnd();

    if (line.trim() === "") {
      list = null;
      continue;
    }

    let match;
    if ((match = line.match(BULLET)) || (match = line.match(ORDERED))) {
      const type = BULLET.test(line) ? "ul" : "ol";
      if (!list || list.type !== type) {
        list = { type, items: [] };
        blocks.push(list);
      }
      list.items.push(parseInline(match[1], maxCite));
    } else if ((match = line.match(HEADING))) {
      list = null;
      blocks.push({
        type: "p",
        bold: true,
        inline: parseInline(match[1], maxCite),
      });
    } else {
      list = null;
      blocks.push({ type: "p", inline: parseInline(line.trim(), maxCite) });
    }
  }

  return blocks;
}
