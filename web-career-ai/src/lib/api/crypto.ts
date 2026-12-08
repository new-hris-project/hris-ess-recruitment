import "server-only";
import { createDecipheriv } from "node:crypto";

/**
 * Dekripsi body respons API Laravel (BaseController::uencode di api-portal-recruitment & api-recruitment-login):
 * AES-256-CBC dengan kunci APP_SALT, ciphertext base64 lalu IV base64 (24 karakter) di ujungnya. Respons sukses
 * dienkripsi; respons error JSON biasa. APP_SALT hanya ada di server (env), tidak pernah ke browser.
 */
function key() {
  const salt = process.env.APP_SALT;
  if (!salt) throw new Error("APP_SALT belum diisi (lihat docs/deployment.md).");
  // openssl_encrypt memotong / mengisi nol kunci yang tidak 32 byte; disamakan di sini
  const k = Buffer.alloc(32);
  Buffer.from(salt, "utf8").copy(k);
  return k;
}

export function udecode(value: string): string {
  if (value.length <= 24) return value;
  const iv = Buffer.from(value.slice(-24), "base64");
  const decipher = createDecipheriv("aes-256-cbc", key(), iv);
  return Buffer.concat([decipher.update(value.slice(0, -24), "base64"), decipher.final()]).toString("utf8");
}

/** Body JSON respons API: dibaca langsung, atau didekripsi dulu bila terenkripsi. Null bila bukan JSON sama sekali. */
export function readBody(text: string): unknown {
  try {
    return JSON.parse(text);
  } catch {
    // tanpa APP_SALT respons terenkripsi tidak terbaca: gagal jelas, jangan dibaca sebagai "login salah"
    key();
    try {
      return JSON.parse(udecode(text.trim()));
    } catch {
      return null;
    }
  }
}
