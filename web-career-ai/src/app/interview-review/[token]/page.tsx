import type { Metadata } from "next";
import { Logo } from "@/components/brand";
import { getInterviewReviewStatus } from "@/lib/services/interview-review";
import { InterviewReviewApp } from "./interview-review-app";

/** Link pribadi: tidak di-index & tidak disimpan di cache mana pun. */
export const metadata: Metadata = {
  title: "Persetujuan Form Penilaian Wawancara",
  robots: { index: false, follow: false },
  referrer: "no-referrer",
};

export const dynamic = "force-dynamic";

/**
 * Persetujuan form penilaian interview user, dibuka dari link yang dikirim recruiter tanpa login (/interview-review/{token}).
 * Penyetuju memasukkan NIK, melihat form yang dikirim pengisi form (hanya baca), lalu menyetujui atau menolak dengan alasan.
 */
export default async function InterviewReviewPage({ params }: PageProps<"/interview-review/[token]">) {
  const { token } = await params;
  const status = await getInterviewReviewStatus(token);

  return (
    <div className="flex min-h-full flex-1 flex-col bg-page">
      <header className="border-b border-line bg-white">
        <div className="mx-auto flex h-16 w-full max-w-6xl items-center justify-between px-4 sm:px-6">
          <Logo href="#" label="Interview" />
          <span className="rounded-sm border border-danger-line bg-danger-soft px-2 py-1 text-[11.5px] font-semibold text-danger-dark">
            Pribadi &amp; Rahasia
          </span>
        </div>
      </header>
      <main className="flex-1">
        <InterviewReviewApp token={token} status={status} />
      </main>
    </div>
  );
}
