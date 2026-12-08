import type { Metadata } from "next";
import { Logo } from "@/components/brand";
import { getInterviewFormStatus } from "@/lib/services/interview-form";
import { InterviewFormApp } from "./interview-form-app";

/** Link pribadi: tidak di-index & tidak disimpan di cache mana pun. */
export const metadata: Metadata = {
  title: "Form Penilaian Wawancara",
  robots: { index: false, follow: false },
  referrer: "no-referrer",
};

export const dynamic = "force-dynamic";

/**
 * Form penilaian interview dari sisi user, dibuka dari link di email undangan tanpa login (/interview-form/{token}).
 * User memasukkan NIK dulu; form yang dikirim menunggu persetujuan penyetuju dan masih bisa diubah ("Ubah form") selama belum disetujui.
 * Link berlaku sampai 7 hari setelah jadwal interview.
 */
export default async function InterviewFormPage({ params }: PageProps<"/interview-form/[token]">) {
  const { token } = await params;
  const status = await getInterviewFormStatus(token);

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
        <InterviewFormApp token={token} status={status} />
      </main>
    </div>
  );
}
