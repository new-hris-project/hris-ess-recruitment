#!/usr/bin/env node
/**
 * Jalankan `next build` / `next start` untuk environment tertentu.
 *
 *   node scripts/next-env.mjs <development|production> <build|start> [argumen next lain]
 *
 * Nilai per environment ada di src/config/environment.ts (dipilih lewat APP_ENV). Rahasia (APP_SALT,
 * REVALIDATE_SECRET) dibaca Next.js dari `.env.local`. Folder hasil build dipisah:
 * development → `.next-dev`, production → `.next`.
 */
import { createRequire } from "node:module";
import { spawn } from "node:child_process";

const TARGETS = ["development", "production"];
const COMMANDS = ["build", "start"];
const [target, command, ...rest] = process.argv.slice(2);

if (!TARGETS.includes(target) || !COMMANDS.includes(command)) {
  console.error("Pemakaian: node scripts/next-env.mjs <development|production> <build|start> [...]");
  process.exit(1);
}

process.env.APP_ENV = target;
process.env.NEXT_DIST_DIR = target === "production" ? ".next" : ".next-dev";

const next = createRequire(import.meta.url).resolve("next/dist/bin/next");
const child = spawn(process.execPath, [next, command, ...rest], { stdio: "inherit", env: process.env });
child.on("exit", (code) => process.exit(code ?? 1));
