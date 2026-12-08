"use client";

import type { Ref } from "./portal-types";

export {
  cityKey,
  DOC_FIELDS,
  NO_OCR,
  type DocField,
  type DocFieldType,
} from "./document-fields";

/**
 * Membaca dokumen administrasi di browser kandidat (Tesseract.js, gratis; file tidak dikirim ke layanan lain). Hasilnya
 * hanya isian awal: kandidat memeriksa dan memperbaiki sebelum disimpan, jadi pembacaan tidak perlu sempurna.
 * PDF: halaman pertama digambar dulu (pdf.js) lalu dibaca.
 */

/** Versi pdfjs-dist yang terpasang; worker-nya diambil dari CDN yang sama dengan data bahasa Tesseract. */
const PDFJS_VERSION = "6.5.438";

/** Gambar dokumen di canvas: foto apa adanya, PDF halaman pertama. */
async function toCanvas(file: File): Promise<HTMLCanvasElement> {
  const canvas = document.createElement("canvas");
  if (file.type === "application/pdf") {
    const pdfjs = await import("pdfjs-dist");
    pdfjs.GlobalWorkerOptions.workerSrc = `https://cdn.jsdelivr.net/npm/pdfjs-dist@${PDFJS_VERSION}/build/pdf.worker.min.mjs`;
    const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer() })
      .promise;
    const page = await pdf.getPage(1);
    const viewport = page.getViewport({ scale: 2 });
    canvas.width = viewport.width;
    canvas.height = viewport.height;
    await page.render({ canvas, viewport }).promise;
    return canvas;
  }
  const bitmap = await createImageBitmap(file);
  canvas.width = bitmap.width;
  canvas.height = bitmap.height;
  canvas.getContext("2d")!.drawImage(bitmap, 0, 0);
  bitmap.close();
  return canvas;
}

/**
 * Siapkan gambar untuk OCR: diperbesar (lebar ±2000 px), abu-abu, kontras direntangkan, lalu hitam-putih pada batas
 * `threshold` (0–255). Latar bercorak (KTP, kartu BPJS) hilang sehingga teks jauh lebih terbaca daripada foto aslinya.
 */
function prepare(
  source: HTMLCanvasElement,
  threshold: number,
): HTMLCanvasElement {
  const scale = Math.min(3, Math.max(1, 2000 / source.width));
  const canvas = document.createElement("canvas");
  canvas.width = Math.round(source.width * scale);
  canvas.height = Math.round(source.height * scale);
  const ctx = canvas.getContext("2d", { willReadFrequently: true })!;
  ctx.imageSmoothingQuality = "high";
  ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
  const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
  const px = img.data;
  const gray = new Uint8ClampedArray(px.length / 4);
  const hist = new Uint32Array(256);
  for (let i = 0; i < gray.length; i++) {
    const g =
      (px[i * 4] * 299 + px[i * 4 + 1] * 587 + px[i * 4 + 2] * 114) / 1000;
    gray[i] = g;
    hist[gray[i]]++;
  }
  // batas gelap / terang = persentil 1% dan 99%, supaya satu titik ekstrem tidak merusak rentang
  const cut = gray.length * 0.01;
  let lo = 0;
  let hi = 255;
  for (let acc = 0; lo < 255 && (acc += hist[lo]) < cut; lo++);
  for (let acc = 0; hi > 0 && (acc += hist[hi]) < cut; hi--);
  const range = Math.max(1, hi - lo);
  for (let i = 0; i < gray.length; i++) {
    const v = ((gray[i] - lo) * 255) / range > threshold ? 255 : 0;
    px[i * 4] = px[i * 4 + 1] = px[i * 4 + 2] = v;
  }
  ctx.putImageData(img, 0, 0);
  return canvas;
}

/**
 * Teks dokumen dari beberapa bacaan, berurutan: hitam-putih batas 150 (cocok untuk KTP / KK), batas 40 lalu 55 (teks gelap di latar
 * hijau / bergradasi seperti kartu BPJS), lalu gambar aslinya (kadang lebih tepat untuk angka). parseDocuments menggabungkannya.
 * `enough` dicek setelah tiap bacaan: true = berhenti, bacaan berikutnya dilewati. `onProgress` menerima 0–1.
 */
export async function readDocumentTexts(
  file: File,
  onProgress?: (p: number) => void,
  enough?: (texts: string[]) => boolean,
): Promise<string[]> {
  const original = await toCanvas(file);
  const images = [
    () => prepare(original, 150),
    () => prepare(original, 40),
    () => prepare(original, 55),
    () => original,
  ];
  const { createWorker } = await import("tesseract.js");
  let pass = 0;
  const worker = await createWorker("ind", undefined, {
    logger: (m) => {
      if (m.status === "recognizing text")
        onProgress?.((pass + m.progress) / images.length);
    },
  });
  try {
    const texts: string[] = [];
    for (; pass < images.length; pass++) {
      texts.push((await worker.recognize(images[pass]())).data.text);
      if (enough?.(texts)) break;
    }
    return texts;
  } finally {
    await worker.terminate();
  }
}

// ---------------------------------------------------------------------------------------------------------------
// Pemilah teks per dokumen

export type DocMasters = {
  agama: Ref[];
  status_pernikahan: Ref[];
  negara: Ref[];
};
export type Parsed = Record<string, string>;

const MONTHS: Record<string, string> = {
  januari: "01",
  februari: "02",
  maret: "03",
  april: "04",
  mei: "05",
  juni: "06",
  juli: "07",
  agustus: "08",
  september: "09",
  oktober: "10",
  november: "11",
  desember: "12",
};

/** Huruf yang sering tertukar dengan angka oleh OCR (O→0, I/l→1, S→5, B→8, Z→2) di bagian yang seharusnya angka. */
const asDigits = (s: string) =>
  s
    .replace(/[Oo]/g, "0")
    .replace(/[Il|]/g, "1")
    .replace(/S/g, "5")
    .replace(/B/g, "8")
    .replace(/Z/g, "2")
    .replace(/\D/g, "");

/** Deretan angka (boleh dipisah spasi, titik, strip) dengan panjang [min, max] setelah dibersihkan. */
function digitRun(
  text: string,
  min: number,
  max: number,
  after?: RegExp,
): string | undefined {
  const source = after ? (text.split(after)[1] ?? "") : text;
  for (const m of source.matchAll(
    /[0-9OoIlSBZ][0-9OoIlSBZ .\-]{3,30}[0-9OoIlSBZ]/g,
  )) {
    const d = asDigits(m[0]);
    // hanya potongan yang sebagian besar memang angka
    if (
      d.length >= min &&
      d.length <= max &&
      d.length >= m[0].replace(/[\s.\-]/g, "").length * 0.7
    )
      return d;
  }
}

/** Nilai di baris berlabel ("Nama : BUDI" atau "Nama BUDI"). */
function labeled(lines: string[], label: RegExp): string | undefined {
  for (const line of lines) {
    const m = line.match(label);
    if (!m) continue;
    const value = line
      .slice((m.index ?? 0) + m[0].length)
      .replace(/^[\s:;.,=\-?!|_"'“”‘’]+/, "")
      .trim();
    if (value) return value;
  }
}

/** Tanggal "12-05-1990", "12/05/1990" atau "12 Mei 1990" → "1990-05-12". */
function findDate(text: string): string | undefined {
  const num = text.match(/\b(\d{1,2})[-\/. ](\d{1,2})[-\/. ](\d{4})\b/);
  if (num)
    return `${num[3]}-${num[2].padStart(2, "0")}-${num[1].padStart(2, "0")}`;
  const word = text.match(
    new RegExp(
      `\\b(\\d{1,2})\\s+(${Object.keys(MONTHS).join("|")})\\s+(\\d{4})\\b`,
      "i",
    ),
  );
  if (word)
    return `${word[3]}-${MONTHS[word[2].toLowerCase()]}-${word[1].padStart(2, "0")}`;
}

/** Kode master yang namanya muncul di teks (nama terpanjang dulu supaya "BANK BCA SYARIAH" menang dari "BANK BCA"). */
function matchMaster(
  text: string,
  list: Ref[],
  alias: Record<string, string> = {},
): string | undefined {
  const upper = ` ${text
    .toUpperCase()
    .replace(/[^A-Z0-9 ]/g, " ")
    .replace(/\s+/g, " ")} `;
  for (const [word, name] of Object.entries(alias)) {
    if (upper.includes(` ${word} `)) {
      const hit = list.find((r) => r.nama.toUpperCase() === name.toUpperCase());
      if (hit) return hit.kode;
    }
  }
  const sorted = [...list].sort((a, b) => b.nama.length - a.nama.length);
  return sorted.find((r) =>
    upper.includes(
      ` ${r.nama
        .toUpperCase()
        .replace(/[^A-Z0-9 ]/g, " ")
        .replace(/\s+/g, " ")} `,
    ),
  )?.kode;
}

/** Bagian awal yang huruf besar / angka (isian KTP selalu huruf besar); sisa coretan OCR di belakangnya dibuang. */
export const upperRun = (s?: string) =>
  s
    ?.match(/[A-Z0-9][A-Z0-9 .,'\/\-]*[A-Z0-9.]/)?.[0]
    .replace(/\s+/g, " ")
    // tanda baca yang berdiri sendiri di ujung ("CAHYONO .") adalah coretan OCR
    .replace(/\s+[.,\-]+$/, "")
    .trim() || undefined;

/** Isian alamat tanpa coretan pendek di ujungnya ("DUSUN X M", "LABRUK KIDUL - MA"). */
const place = (s?: string) =>
  upperRun(s)
    ?.replace(/(\s+-?\s*[A-Z]{1,2}\.?)+$/, "")
    .trim() || undefined;

const DATE = /(\d{1,2})[-\/. ](\d{1,2})[-\/. ](\d{4})/;

function parseKtp(text: string, lines: string[], m: DocMasters): Parsed {
  const out: Parsed = {};
  const upper = text.toUpperCase();
  out.nik =
    digitRun(labeled(lines, /\bNIK\b/i) ?? "", 16, 16) ??
    digitRun(text, 16, 16) ??
    "";
  out.nama = upperRun(labeled(lines, /\bNama\b/i)) ?? "";

  // tempat & tanggal lahir: baris berlabel, atau baris pertama yang berisi tanggal (label sering salah baca)
  const lahirLine =
    lines.find((l) => /Tempat|Tgl|Lahir/i.test(l) && DATE.test(l)) ??
    lines.find((l) => DATE.test(l) && !/Berlaku|Hingga/i.test(l));
  if (lahirLine) {
    out.tanggal_lahir = findDate(lahirLine) ?? "";
    const place = lahirLine.match(
      /([A-Z][A-Z .]{2,}?)[\s,.:]*\d{1,2}[-\/. ]\d{1,2}[-\/. ]\d{4}/,
    );
    out.tempat_lahir_text = place?.[1].trim() ?? "";
  }

  out.jenis_kelamin = /PEREMPUAN|WANITA/.test(upper)
    ? "P"
    : /LAKI/.test(upper)
      ? "L"
      : "";

  const rtRaw = labeled(lines, /\bRT\s*[\/A]?\s*R?W\b|RT\s*\/\s*RW/i);
  // "(" atau "O" di depan biasanya angka 0
  const rtDigits = rtRaw
    ? rtRaw.replace(/^[(\[{Oo]/, "0").replace(/[^0-9]/g, "")
    : "";
  // "056/008" sering terbaca "0567008" (garis miring jadi 7): ambil 3 angka depan dan 3 angka belakang
  const rt =
    rtDigits.length >= 6
      ? `${rtDigits.slice(0, 3)}/${rtDigits.slice(-3)}`
      : undefined;
  const kel = place(labeled(lines, /Ke[lt1i]\s*\/?\s*Desa|\bDesa\b/i));
  const kec = place(labeled(lines, /Kec[a-z]*m?a?tan|Ketamaran|\bKec\b/i));
  out.alamat = [
    place(labeled(lines, /\bAla[mn]a?t?\b/i)),
    rt && `RT/RW ${rt}`,
    kel && `Kel. ${kel}`,
    kec && `Kec. ${kec}`,
  ]
    .filter(Boolean)
    .join(", ");

  // agama: dari barisnya, atau kata agama mana pun di teks
  out.kode_agama =
    matchMaster(labeled(lines, /Agama/i) ?? "", m.agama) ??
    matchMaster(
      upper.match(
        /\b(ISLAM|KRISTEN|KATOLIK|KATHOLIK|HINDU|BUDHA|BUDDHA|KONGHUCU|KHONGHUCU)\b/,
      )?.[0] ?? "",
      m.agama,
    ) ??
    "";

  const status = (
    labeled(lines, /Perkawinan|Perkawman|Status/i) ?? upper
  ).toUpperCase();
  out.kode_status_pernikahan =
    (/BELUM/.test(status)
      ? matchMaster("BELUM NIKAH", m.status_pernikahan)
      : /CERAI/.test(status)
        ? matchMaster(
            out.jenis_kelamin === "P" ? "JANDA" : "DUDA",
            m.status_pernikahan,
          )
        : /KAWIN/.test(status)
          ? matchMaster("NIKAH", m.status_pernikahan)
          : undefined) ?? "";
  if (/\bWNI\b/.test(upper))
    out.kewarganegaraan = matchMaster("INDONESIA", m.negara) ?? "";
  return out;
}

function parseKk(text: string): Parsed {
  return {
    no_kk: digitRun(text, 16, 16, /\bNo\b/i) ?? digitRun(text, 16, 16) ?? "",
  };
}

/** NIK yang cocok dengan tanggal lahir: digit 7–12 = TTBBYY (perempuan: tanggal + 40). */
function nikMatchesBirth(nik: string, birth?: string): boolean {
  const b = birth?.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  if (!b || nik.length !== 16) return false;
  const day = Number(nik.slice(6, 8));
  return (
    (day === Number(b[3]) || day - 40 === Number(b[3])) &&
    nik.slice(8, 10) === b[2] &&
    nik.slice(10, 12) === b[1].slice(2)
  );
}

/** NIK hasil bacaan KTP sudah cocok dengan tanggal lahirnya. */
export const nikValid = (parsed: Parsed) =>
  !!parsed.nik && nikMatchesBirth(parsed.nik, parsed.tanggal_lahir);

/**
 * Gabungan beberapa bacaan dokumen yang sama (lihat readDocumentTexts): per isian, bacaan pertama yang terisi. NIK KTP dipilih
 * yang cocok dengan tanggal lahir bila ada.
 */
export function parseDocuments(
  kode: string,
  texts: string[],
  masters: DocMasters,
): Parsed {
  const all = texts.map((t) => parseDocument(kode, t, masters));
  const out: Parsed = {};
  for (const parsed of all)
    for (const [k, v] of Object.entries(parsed)) if (v && !out[k]) out[k] = v;
  if (kode === "KTP") {
    const valid = all
      .map((p) => p.nik)
      .find((nik) => nik && nikMatchesBirth(nik, out.tanggal_lahir));
    if (valid) out.nik = valid;
  }
  return out;
}

/** Isian awal dari teks dokumen; yang tidak terbaca dibiarkan kosong. `tempat_lahir_text` = nama kota untuk kotak cari. */
export function parseDocument(
  kode: string,
  text: string,
  masters: DocMasters,
): Parsed {
  const lines = text
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter(Boolean);
  switch (kode) {
    case "KTP":
      return parseKtp(text, lines, masters);
    case "KK":
      return parseKk(text);
    case "NPWP":
      return {
        no_npwp:
          digitRun(text, 15, 16, /NPWP/i) ?? digitRun(text, 15, 16) ?? "",
      };
    case "BPJS_KES":
      return { nomor_kartu: digitRun(text, 13, 13) ?? "" };
    case "BPJS_TK":
      return {
        nomor_kpj:
          digitRun(text, 11, 11, /KPJ/i) ?? digitRun(text, 11, 11) ?? "",
      };
    default:
      return {};
  }
}
