import { NextResponse, type NextRequest } from "next/server";

/** Halaman portal yang memang harus bisa dibuka tanpa sesi (tombol "Masuk" di header, link reset password dari email). */
const PUBLIC_PORTAL = ["/portal/login", "/portal/forgot-password", "/portal/reset-password"];

/**
 * Penjaga optimistis portal kandidat (Web B). Pemeriksaan sebenarnya tetap
 * dilakukan di layout, service, dan server action.
 *
 * Tanpa sesi:
 * - browser yang pernah login (cookie fr_portal) → diarahkan ke login, misalnya sesi habis;
 * - tamu (tidak pernah login) → 404, supaya struktur portal tidak terlihat dan tidak bisa
 *   ditelusuri. Tamu masuk lewat /portal/login (tombol "Masuk" di header) atau link dari email HRIS.
 */
export function proxy(req: NextRequest) {
  const { pathname, search } = req.nextUrl;
  if (PUBLIC_PORTAL.some((p) => pathname.startsWith(p))) return NextResponse.next();

  const hasSession = req.cookies.has("fr_session") && req.cookies.get("fr_role")?.value === "candidate";
  if (hasSession) return NextResponse.next();

  if (req.cookies.has("fr_portal")) {
    const url = new URL("/portal/login", req.url);
    if (pathname !== "/portal") url.searchParams.set("next", pathname + search);
    return NextResponse.redirect(url);
  }
  // Rewrite ke route yang tidak ada → halaman 404 standar dengan status 404.
  return NextResponse.rewrite(new URL("/_not-found-portal", req.url));
}

export const config = {
  matcher: ["/portal/:path*"],
};
