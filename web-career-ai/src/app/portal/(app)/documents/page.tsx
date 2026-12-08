import type { Metadata } from "next";
import { CheckCircle2, Circle, FileText, XCircle } from "lucide-react";
import {
  getDocumentRequests,
  getMasters,
  getProfile,
  getStatus,
  searchMaster,
} from "@/lib/services/portal";
import { DOC_FIELDS } from "@/lib/document-fields";
import {
  Badge,
  BackLink,
  EmptyState,
  PageHeader,
  Panel,
  PanelHeader,
} from "@/components/ui";
import { cn, wib } from "@/lib/format";
import type { AdminDocument } from "@/lib/portal-types";
import { getI18n } from "@/i18n/server";
import { DocumentUpload } from "./document-upload";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.documents.metaTitle };
}

/** Latar baris per status: yang sudah selesai sedikit berwarna supaya yang belum diunggah langsung terlihat. */
const ROW: Record<AdminDocument["status"], string> = {
  requested: "",
  uploaded: "bg-teal-50/50",
  approved: "bg-ok-soft/60",
  rejected: "bg-danger-soft/50",
};

/** Ikon status di depan nama dokumen. */
function StatusIcon({ status }: { status: AdminDocument["status"] }) {
  if (status === "approved")
    return <CheckCircle2 aria-hidden className="size-5 shrink-0 text-ok" />;
  if (status === "uploaded")
    return (
      <CheckCircle2 aria-hidden className="size-5 shrink-0 text-teal-700" />
    );
  if (status === "rejected")
    return <XCircle aria-hidden className="size-5 shrink-0 text-danger" />;
  return <Circle aria-hidden className="size-5 shrink-0 text-subtle" />;
}

const TONE = {
  requested: "neutral",
  uploaded: "info",
  approved: "ok",
  rejected: "danger",
} as const;

/**
 * Dokumen administrasi (GET /portal/document-administrations): unggah per dokumen; yang ditolak diunggah ulang. Dokumen yang punya
 * isian (KTP, KK, NPWP, ...) dibaca otomatis di browser dan datanya diperiksa kandidat sebelum disimpan.
 */
export default async function DocumentsPage() {
  const [{ t, f }, requests, me, masters, profile] = await Promise.all([
    getI18n(),
    getDocumentRequests(),
    getStatus(),
    getMasters(),
    getProfile(),
  ]);
  // IPK sudah ada di profil: transkrip cukup file-nya
  const hasIpk =
    profile.detail?.ipk !== null &&
    profile.detail?.ipk !== undefined &&
    String(profile.detail.ipk).trim() !== "";
  // nama kota tempat lahir KTP yang tersimpan (kotak cari menampilkan namanya, bukan kodenya)
  const kotaKode = requests
    .flatMap((r) => r.documents)
    .find((doc) => doc.kode_dokumen === "KTP")?.data?.tempat_lahir;
  // NIK KTP yang tersimpan: NPWP seorang WNI (dokumen NPWP)
  const ktpNik = requests
    .flatMap((r) => r.documents)
    .find((doc) => doc.kode_dokumen === "KTP")?.data?.nik;
  const docMasters = {
    jenis_kelamin: masters.jenis_kelamin,
    agama: masters.agama,
    status_pernikahan: masters.status_pernikahan,
    negara: masters.negara,
    bank: masters.bank,
  };
  const kotaLabel = kotaKode
    ? (await searchMaster("kota", { kode: String(kotaKode) }))[0]?.nama
    : undefined;
  const d = t.portal.documents;
  const inProcess = me.status_rekrutmen === "in_process";

  return (
    <div className="max-w-3xl space-y-6">
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader title={d.title} description={d.intro} />
      {requests.length === 0 ? (
        <Panel>
          <EmptyState title={d.none} body={d.intro} />
        </Panel>
      ) : (
        requests.map((req) => {
          const required = req.documents.filter((doc) => doc.wajib !== false);
          const approved = required.filter(
            (doc) => doc.status === "approved",
          ).length;
          // sudah diunggah = menunggu HR atau disetujui (yang ditolak harus diunggah ulang)
          const uploaded = required.filter(
            (doc) => doc.status === "uploaded" || doc.status === "approved",
          ).length;
          const open = inProcess && req.status === "open";
          return (
            <Panel key={req.id}>
              <PanelHeader
                title={d.progress(uploaded, required.length)}
                eyebrow={
                  req.deadline
                    ? d.deadline(f.date(wib(req.deadline)))
                    : undefined
                }
                action={
                  <Badge
                    tone={
                      req.status === "passed"
                        ? "ok"
                        : req.status === "open"
                          ? "info"
                          : "neutral"
                    }
                  >
                    {d.requestStatus[req.status]}
                  </Badge>
                }
              />
              <div className="space-y-1.5 border-b border-line-soft px-5 py-3">
                <div className="h-2 overflow-hidden rounded-full bg-surface-muted">
                  <div
                    className="h-full rounded-full bg-teal-700 transition-all"
                    style={{
                      width: `${required.length ? (uploaded / required.length) * 100 : 0}%`,
                    }}
                  />
                </div>
                <p className="text-[12.5px] text-muted">
                  {d.approvedCount(approved)}
                  {open &&
                    uploaded === required.length &&
                    required.length > 0 && <> · {d.allUploaded}</>}
                </p>
              </div>
              {req.status === "failed" && inProcess && (
                <p className="border-b border-line-soft px-5 py-3 text-sm text-muted">
                  {d.failedNote}
                </p>
              )}
              <ul className="divide-y divide-line-soft">
                {req.documents.map((doc) => (
                  <li key={doc.id} className={cn("px-5 py-4", ROW[doc.status])}>
                    {(open && doc.status !== "approved") ||
                    (DOC_FIELDS[doc.kode_dokumen] && doc.data) ? (
                      <DocumentUpload
                        requestId={req.id}
                        doc={doc}
                        masters={docMasters}
                        kotaLabel={kotaLabel}
                        ktpNik={ktpNik ? String(ktpNik) : undefined}
                        editable={open && doc.status !== "approved"}
                        fileOnly={
                          doc.kode_dokumen === "TRANSKRIP" &&
                          hasIpk &&
                          !doc.data
                        }
                      >
                        <DocInfo doc={doc} req={req.id} d={d} />
                      </DocumentUpload>
                    ) : (
                      <div className="text-sm">
                        <DocInfo doc={doc} req={req.id} d={d} />
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            </Panel>
          );
        })
      )}
    </div>
  );
}

type I18n = Awaited<ReturnType<typeof getI18n>>;

/** Nama, status, keterangan, alasan ditolak, dan file tersimpan satu dokumen. */
function DocInfo({
  doc,
  req,
  d,
}: {
  doc: AdminDocument;
  req: number;
  d: I18n["t"]["portal"]["documents"];
}) {
  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        <StatusIcon status={doc.status} />
        <p className="font-semibold text-heading">{doc.nama}</p>
        {doc.wajib === false && <Badge tone="neutral">{d.optional}</Badge>}
        <Badge tone={TONE[doc.status]}>{d.status[doc.status]}</Badge>
      </div>
      {doc.wajib === false && doc.status === "requested" && (
        <p className="mt-0.5 text-muted">{d.optionalHint}</p>
      )}
      {doc.deskripsi && <p className="mt-0.5 text-muted">{doc.deskripsi}</p>}
      {doc.status === "rejected" && doc.alasan_ditolak && (
        <p className="mt-1 text-danger-dark">
          {d.rejected(doc.alasan_ditolak)}
        </p>
      )}
      {doc.has_file && (
        <a
          href={`/portal/files/document-administrations/${req}/documents/${doc.id}/file`}
          download
          className="mt-1.5 inline-flex items-center gap-1.5 font-medium text-teal-900 hover:underline"
        >
          <FileText aria-hidden className="size-4" /> {doc.nama_file ?? d.view}
        </a>
      )}
    </>
  );
}
