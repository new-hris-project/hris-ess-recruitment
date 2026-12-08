#!/usr/bin/env node
/**
 * Bangun web-career lalu kemas hasilnya jadi folder siap-upload ke server (setara `build-hris` untuk web-hris).
 *
 *   node scripts/package.mjs <development|production> [folder-tujuan]
 *
 * Folder tujuan bawaan: ../build-career untuk development maupun production. Repo itu punya dua branch: `development`
 * (server cPanel dev) dan `main` (production, server Windows; paket ini menyertakan folder deploy/). Script pindah branch
 * sendiri sesuai target. Isinya hanya hasil build mandiri Next.js (server.js, folder
 * static, public) — TANPA file .env. Nilai per environment diambil dari src/config/environment.ts; rahasia server
 * (APP_SALT, REVALIDATE_SECRET) diisi di Environment variables cPanel (dev) atau file env di luar folder aplikasi (production). Folder .git di tujuan dipertahankan.
 * Setelah build, script bertanya (y/n) sebelum commit & push folder tujuan ke GitHub.
 */
import { existsSync, readdirSync, rmSync, cpSync, mkdirSync, renameSync, writeFileSync } from "node:fs";
import { spawnSync } from "node:child_process";
import { createRequire } from "node:module";
import { join, resolve } from "node:path";
import { createInterface } from "node:readline/promises";

const TARGETS = ["development", "production"];
const [target, destArg] = process.argv.slice(2);
if (!TARGETS.includes(target)) {
  console.error("Pemakaian: node scripts/package.mjs <development|production> [folder-tujuan]");
  process.exit(1);
}

const distDir = target === "production" ? ".next" : ".next-dev";
const dest = resolve(destArg ?? "../build-career");
const env = { ...process.env, APP_ENV: target, NEXT_DIST_DIR: distDir, NEXT_STANDALONE: "1" };

// Di Windows, SSL bawaan Git (openssl) bisa menolak sertifikat GitHub; pakai penyimpanan sertifikat Windows.
const ssl = process.platform === "win32" ? ["-c", "http.sslBackend=schannel"] : [];
const git = (args, cwd = dest) => spawnSync("git", [...ssl, ...args], { cwd, encoding: "utf8", maxBuffer: 64 * 1024 * 1024 });
const out = (args, cwd) => git(args, cwd).stdout?.trim() ?? "";

// Satu branch per environment di repo build: development → `development`, production → `main`.
// Dicek sebelum build supaya salah branch ketahuan lebih awal, bukan setelah build selesai.
const branchFor = target === "production" ? "main" : "development";
ensureBranch();

console.log(`> build ${target.toUpperCase()} — APP_ENV=${target}, nilai dari src/config/environment.ts, folder ${distDir}`);
console.log(`  (file .env* di PC disembunyikan selama build: rahasia PC tidak ikut ke paket)
`);
rmSync(distDir, { recursive: true, force: true });

// `next build` selalu memuat sendiri .env.production.local, .env.local, .env.production, dan .env. Paket untuk server
// tidak boleh bergantung pada file env di PC, jadi selama build file-file itu disembunyikan (diganti nama
// *.package-hidden) lalu dikembalikan.
const HIDDEN = ".package-hidden";
const nextEnvFiles = [".env.production.local", ".env.local", ".env.production", ".env"];
// Sisa build yang terputus sebelumnya: kembalikan dulu.
for (const f of nextEnvFiles) if (existsSync(f + HIDDEN) && !existsSync(f)) renameSync(f + HIDDEN, f);
const hidden = nextEnvFiles.filter((f) => existsSync(f));
const restoreEnvFiles = () => {
  for (const f of hidden) if (existsSync(f + HIDDEN)) renameSync(f + HIDDEN, f);
};
for (const f of hidden) renameSync(f, f + HIDDEN);
process.on("SIGINT", () => {
  restoreEnvFiles();
  process.exit(130);
});

const next = createRequire(import.meta.url).resolve("next/dist/bin/next");
let build;
try {
  build = spawnSync(process.execPath, [next, "build"], { stdio: "inherit", env });
} finally {
  restoreEnvFiles();
}
if (build.status !== 0) process.exit(build.status ?? 1);

syncDest();

// Kosongkan tujuan, kecuali .git agar bisa langsung commit & push dari sana.
mkdirSync(dest, { recursive: true });
for (const entry of readdirSync(dest)) if (entry !== ".git") rmSync(join(dest, entry), { recursive: true, force: true });

cpSync(join(distDir, "standalone"), dest, { recursive: true });
// Next menyalin .env.production ke hasil mandiri; env server tidak boleh ikut terbawa.
for (const entry of readdirSync(dest)) if (entry.startsWith(".env")) rmSync(join(dest, entry), { force: true });
cpSync(join(distDir, "static"), join(dest, distDir, "static"), { recursive: true });
if (existsSync("public")) cpSync("public", join(dest, "public"), { recursive: true });
// Di server, clone repo ini sekaligus Document Root domain dan Application root (public_html/build-career).
// File yang dibuat cPanel / server di folder itu tidak ikut git, supaya "Update from Remote" tidak bentrok:
// .htaccess (blok Passenger + aturan blokir unduhan, lihat docs/deployment.md), .well-known (SSL), tmp, log.
writeFileSync(
  join(dest, ".gitignore"),
  `# Dibuat oleh scripts/package.mjs (web-career): file milik server, bukan hasil build.
.htaccess
.well-known/
tmp/
stderr.log
logs/
`,
);

const isProd = target === "production";
// Paket production dipasang di server Windows sendiri (bukan cPanel): sertakan skrip deploy, service, dan contoh konfigurasi.
if (isProd) cpSync("scripts/deploy-kit", join(dest, "deploy"), { recursive: true });
writeFileSync(
  join(dest, "README.md"),
  isProd
    ? `# web-career — build production

Hasil \`npm run package:prod\` (dibuat ${new Date().toISOString()}), branch \`main\`. Jangan diedit; bangun ulang dari repo web-career.

Server Windows (Node.js 22+, git, NSSM, IIS sebagai reverse proxy):

1. Sekali saja: clone branch \`main\` repo ini ke folder aplikasi (mis. C:\\apps\\web-career).
2. Buat file env DI LUAR folder aplikasi (mis. C:\\config\\web-career.env) dari deploy\\web-career.env.example; isi APP_SALT dst.
3. PowerShell (Administrator): deploy\\install-service.ps1 -EnvFile C:\\config\\web-career.env
4. IIS: reverse proxy ke http://127.0.0.1:3000, contoh deploy\\web.config.sample.
5. Update berikutnya: deploy\\deploy.ps1 (git pull + restart service + cek).

Detail: docs/deployment.md di repo web-career. URL situs & API ditanam dari src/config/environment.ts (EnvironmentProd) saat build;
URL API bisa ditimpa lewat file env tanpa build ulang (restart service).
`
    : `# web-career — build development

Hasil \`npm run package:dev\` (dibuat ${new Date().toISOString()}), branch \`development\`. Jangan diedit; bangun ulang dari repo web-career.

cPanel → Setup Node.js App: Node.js 22.x, mode Production, Application root = clone repo ini
(public_html/build-career, sekaligus Document Root), startup file \`server.js\`. Isi Environment variables:
APP_SALT, REVALIDATE_SECRET. Jangan klik "Run NPM Install".
Update: Git Version Control → Update from Remote, lalu Restart. Langkah lengkap (termasuk aturan .htaccess
yang memblokir unduhan file aplikasi): docs/deployment.md di repo web-career.

Di luar cPanel: \`PORT=3000 node server.js\` (Node.js 22+, env diisi sebagai environment variable).

URL situs & API diambil dari src/config/environment.ts (repo web-career) saat build; ganti = ubah file itu lalu bangun ulang.
`,
);

console.log(`\nSelesai (build ${target.toUpperCase()}) → ${dest}\nJalankan di server: node server.js (lihat README.md di folder itu).`);

await publish();

/**
 * Pastikan repo tujuan berada di branch yang sesuai environment (`development` / `main`), pindah otomatis
 * bila perlu. `development` dibuat dari posisi sekarang bila belum ada (`main` = production sudah ada). Berhenti bila ada perubahan yang belum di-commit, supaya tidak ikut terbawa.
 */
function ensureBranch() {
  if (!existsSync(join(dest, ".git"))) return;
  const current = out(["branch", "--show-current"]);
  if (current === branchFor) return;
  const fail = (msg) => {
    console.error(`\n${msg}`);
    process.exit(1);
  };
  if (out(["status", "--porcelain"])) {
    fail(`Repo tujuan (${dest}) ada di branch "${current || "(detached)"}" dan punya perubahan yang belum di-commit, padahal build ${target} harus di branch "${branchFor}". Commit atau buang perubahan itu dulu, lalu jalankan lagi.`);
  }
  const fetched = git(["fetch", "--quiet", "origin"]).status === 0;
  const has = (ref) => git(["rev-parse", "--verify", "--quiet", ref]).status === 0;
  let args;
  if (has(`refs/heads/${branchFor}`)) args = ["checkout", branchFor];
  else if (has(`refs/remotes/origin/${branchFor}`)) args = ["checkout", "-b", branchFor, "--track", `origin/${branchFor}`];
  else if (!fetched) fail(`Branch "${branchFor}" belum ada di PC ini dan git fetch gagal (jaringan / login GitHub?), jadi tidak bisa dipastikan apakah sudah ada di GitHub. Perbaiki koneksi lalu jalankan lagi.`);
  else if (target === "production") fail(`Branch "${branchFor}" (production) tidak ditemukan di repo tujuan maupun di GitHub. Periksa folder tujuan: ${dest}.`);
  else args = ["checkout", "-b", branchFor];
  const r = git(args);
  if (r.status !== 0) fail(`Gagal pindah ke branch "${branchFor}": ${r.stderr?.trim()}`);
  console.log(`Repo tujuan dipindah dari "${current || "(detached)"}" ke branch "${branchFor}" (${args.includes("-b") && !args.includes("--track") ? "baru" : "sudah ada"}).\n`);
}

/**
 * Samakan repo tujuan dengan GitHub sebelum isinya diganti, supaya rilis dari PC lain tidak membuat push ditolak.
 * Reset campuran (tanpa --hard): hanya memindahkan branch, file di disk tidak disentuh. Dilewati bila ada commit lokal
 * yang belum di-push, supaya commit itu tidak hilang dari branch.
 */
function syncDest() {
  if (!existsSync(join(dest, ".git"))) return;
  const branch = out(["branch", "--show-current"]);
  if (!branch || !out(["remote", "get-url", "origin"])) return;
  if (git(["fetch", "--quiet", "origin"]).status !== 0) {
    console.warn("\nPeringatan: git fetch repo tujuan gagal (jaringan / login GitHub?), jadi belum disamakan.");
    return;
  }
  const upstream = `origin/${branch}`;
  if (git(["rev-parse", "--verify", "--quiet", upstream]).status !== 0) return;
  const [ahead, behind] = out(["rev-list", "--left-right", "--count", `HEAD...${upstream}`]).split(/\s+/).map(Number);
  if (!behind) return;
  if (ahead) {
    console.warn(`
Peringatan: repo tujuan dan ${upstream} sama-sama punya commit baru; samakan manual.`);
    return;
  }
  const incoming = out(["log", "--format=  %h %an: %s", `HEAD..${upstream}`]);
  if (git(["reset", "--quiet", upstream]).status !== 0) {
    console.warn(`
Peringatan: gagal menyamakan repo tujuan dengan ${upstream}.`);
    return;
  }
  console.log(`
Repo tujuan disamakan dengan ${upstream} (${behind} commit baru):
${incoming}`);
}

/** Tawarkan commit + push folder tujuan ke GitHub. Tanpa jawaban "y", tidak ada yang di-commit atau di-push. */
async function publish() {
  const run = (args) => {
    if (spawnSync("git", [...ssl, ...args], { cwd: dest, stdio: "inherit" }).status === 0) return;
    console.error(`\ngit ${args[0]} gagal. Periksa pesan di atas, lalu lanjutkan manual di ${dest}.`);
    process.exit(1);
  };
  const skip = (reason) => console.log(`\nTidak di-push: ${reason}`);

  // Folder tujuan harus repo sendiri; tanpa cek ini git bisa memakai repo di folder induknya.
  if (!existsSync(join(dest, ".git"))) return skip(`${dest} bukan repo git.`);
  const branch = out(["branch", "--show-current"]);
  if (!branch) return skip("repo tujuan tidak sedang berada di sebuah branch.");
  const remote = out(["remote", "get-url", "origin"]);
  if (!remote) return skip("repo tujuan belum punya remote origin.");
  if (!process.stdin.isTTY) return skip("terminal tidak interaktif, jadi tidak bisa bertanya.");

  // Bila GitHub lebih baru (mis. rilis dari PC lain), push pasti ditolak.
  if (git(["fetch", "--quiet", "origin"]).status !== 0) {
    console.warn("\nPeringatan: git fetch gagal (jaringan / login GitHub?).");
  }
  const upstream = `origin/${branch}`;
  const hasUpstream = git(["rev-parse", "--verify", "--quiet", upstream]).status === 0;
  if (hasUpstream && Number(out(["rev-list", "--count", `HEAD..${upstream}`])) > 0) {
    return skip(`${upstream} punya commit yang belum ada di sini. Samakan dulu repo tujuan, lalu jalankan lagi.`);
  }

  const changes = out(["status", "--porcelain", "--untracked-files=all"]).split("\n").filter(Boolean).length;
  const unpushed = hasUpstream ? Number(out(["rev-list", "--count", `${upstream}..HEAD`])) : 0;
  if (!changes && !unpushed) return skip("tidak ada perubahan.");

  const source = process.cwd();
  const hash = out(["log", "-1", "--format=%h"], source) || "unknown";
  const dirty = out(["status", "--porcelain"], source) !== "";
  const message = `${target === "production" ? "prod" : "dev"} build from web-career ${hash}${dirty ? " (+uncommitted)" : ""}`;

  console.log(`\nRemote : ${remote} (${branch})`);
  console.log(`File berubah : ${changes}`);
  if (changes) console.log(`Commit : ${message}`);
  if (unpushed) console.log(`Commit lama yang belum di-push : ${unpushed}`);
  if (dirty) console.warn("Peringatan: web-career punya perubahan yang belum di-commit, dan ikut masuk ke build ini.");

  const rl = createInterface({ input: process.stdin, output: process.stdout });
  rl.on("SIGINT", () => process.exit(130));
  const answer = await rl.question(`\n${changes ? "Commit & push" : "Push"} ke GitHub? (y/n) `);
  rl.close();
  if (!/^(y|yes)$/i.test(answer.trim())) return skip("dibatalkan. Hasil build tetap ada di folder tujuan.");

  if (changes) {
    run(["add", "-A"]);
    run(["commit", "--quiet", "-m", message]);
  }
  run(["push", "-u", "origin", branch]);
  console.log(
    target === "production"
      ? "\nSudah di-push (branch main). Di server Windows: .\\deploy\\deploy.ps1"
      : "\nSudah di-push (branch development). Di cPanel: Git Version Control → Update from Remote, lalu Restart.",
  );
}
