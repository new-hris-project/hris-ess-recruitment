import type { MetadataRoute } from "next";
import { IS_PRODUCTION, SITE_URL } from "@/lib/env";

export default function robots(): MetadataRoute.Robots {
  // Environment development tidak boleh muncul di mesin pencari.
  if (!IS_PRODUCTION) return { rules: { userAgent: "*", disallow: "/" } };
  return {
    rules: {
      userAgent: "*",
      allow: ["/", "/jobs"],
      disallow: ["/portal", "/api", "/*/apply"],
    },
    sitemap: `${SITE_URL}/sitemap.xml`,
  };
}
