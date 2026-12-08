import { PageSkeleton } from "@/components/skeleton";

/** Loading default semua halaman publik (Web A); header & footer tetap tampil. */
export default function Loading() {
  return <PageSkeleton variant="list" className="container-page py-10 lg:py-14" />;
}
