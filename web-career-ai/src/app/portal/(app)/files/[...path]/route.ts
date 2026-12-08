import { portalDownload } from "@/lib/services/portal";

/**
 * Unduhan file milik kandidat, diteruskan dari API dengan token sesi (browser tidak memegang token):
 *   /portal/files/technical-tests/{id}/brief
 *   /portal/files/document-administrations/{id}/documents/{item}/file
 *   /portal/files/offering/letter
 *   /portal/files/offering/signed
 *   /portal/files/cnb/payslips/{id}/file
 *   /portal/files/mcus/{id}/letter
 * Hanya path di bawah ini yang diteruskan; API sendiri memastikan file itu milik kandidat ini.
 */
const ALLOWED = [/^technical-tests\/\d+\/brief$/, /^document-administrations\/\d+\/documents\/\d+\/file$/, /^offering\/(letter|signed)$/, /^cnb\/payslips\/\d+\/file$/, /^mcus\/\d+\/letter$/];

export async function GET(_: Request, { params }: { params: Promise<{ path: string[] }> }) {
  const path = (await params).path.join("/");
  if (!ALLOWED.some((re) => re.test(path))) return new Response("Not found", { status: 404 });

  const res = await portalDownload(`/portal/${path}`);
  if (!res.ok) return new Response(res.status === 401 ? "Unauthorized" : "Not found", { status: res.status === 401 ? 401 : 404 });

  const headers = new Headers({ "Cache-Control": "private, no-store" });
  for (const h of ["content-type", "content-disposition", "content-length"]) {
    const v = res.headers.get(h);
    if (v) headers.set(h, v);
  }
  return new Response(res.body, { headers });
}
