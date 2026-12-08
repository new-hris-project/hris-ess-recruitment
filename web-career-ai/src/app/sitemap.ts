import type { MetadataRoute } from "next";
import { listOpenJobs } from "@/lib/services/jobs";
import { SITE_URL } from "@/lib/env";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const site = SITE_URL;
  const jobs = await listOpenJobs();
  return [
    { url: site, changeFrequency: "weekly", priority: 1 },
    { url: `${site}/jobs`, changeFrequency: "daily", priority: 0.9 },
    ...jobs.map((j) => ({
      url: `${site}/jobs/${j.slug}`,
      lastModified: j.postedAt,
      changeFrequency: "weekly" as const,
      priority: 0.8,
    })),
  ];
}
