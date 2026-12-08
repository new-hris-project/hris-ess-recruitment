/**
 * Jenis file yang bisa diunggah dan batas ukurannya — sama dengan aturan API:
 * CV lamaran (POST /apply) PDF 2 MB; dokumen, slip gaji, offer letter bertanda tangan PDF/JPG/PNG 5 MB; jawaban tes ZIP 20 MB.
 */
export const UPLOAD_KINDS = {
  pdf: { types: ["application/pdf"], extensions: [".pdf"], maxBytes: 2 * 1024 * 1024 },
  document: { types: ["application/pdf", "image/jpeg", "image/png"], extensions: [".pdf", ".jpg", ".jpeg", ".png"], maxBytes: 5 * 1024 * 1024 },
  zip: { types: ["application/zip", "application/x-zip-compressed", "application/x-zip"], extensions: [".zip"], maxBytes: 20 * 1024 * 1024 },
} as const;

export type UploadKind = keyof typeof UPLOAD_KINDS;

/** File sesuai jenis dan ukuran. Tipe ZIP tidak selalu diisi browser, jadi ekstensi juga dicek. */
export function fileAllowed(file: { name: string; type: string; size: number }, kind: UploadKind) {
  const k = UPLOAD_KINDS[kind];
  const typeOk = (k.types as readonly string[]).includes(file.type) || k.extensions.some((e) => file.name.toLowerCase().endsWith(e));
  return typeOk && file.size <= k.maxBytes;
}

/** Batas CV lamaran (dipakai server action lamar). */
export const MAX_UPLOAD_BYTES = UPLOAD_KINDS.pdf.maxBytes;
