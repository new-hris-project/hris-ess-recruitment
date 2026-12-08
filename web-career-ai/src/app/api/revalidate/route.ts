import { revalidatePath, revalidateTag } from "next/cache";
import { NextResponse } from "next/server";

/**
 * Dipanggil Laravel saat PTK di-approve / ditutup, supaya halaman lowongan
 * statis diperbarui tanpa redeploy.
 *
 *   POST /api/revalidate
 *   Header: x-revalidate-secret: <REVALIDATE_SECRET>
 *   Body  : { "slug": "asisten-kebun-riau" }   // opsional
 */
export async function POST(req: Request) {
  const secret = process.env.REVALIDATE_SECRET;
  if (!secret || req.headers.get("x-revalidate-secret") !== secret) {
    return NextResponse.json({ ok: false }, { status: 401 });
  }
  const body = (await req.json().catch(() => ({}))) as { slug?: string };
  // data lowongan di cache data (tag "jobs"), halaman apply ikut memakainya
  revalidateTag("jobs", { expire: 0 });
  revalidatePath("/");
  revalidatePath("/jobs");
  revalidatePath("/sitemap.xml");
  if (body.slug && /^[a-z0-9-]+$/.test(body.slug)) {
    revalidatePath(`/jobs/${body.slug}`);
    revalidatePath(`/jobs/${body.slug}/apply`);
  }
  return NextResponse.json({ ok: true, revalidated: body.slug ?? "all" });
}
