import type { MetadataRoute } from "next";
import { siteUrl } from "@/lib/ads/structured";
import { robotsRules } from "@/lib/seo/robots";

/** robots.txt (K-3-16): the rules are lib/seo/robots.ts. */
export default function robots(): MetadataRoute.Robots {
  return robotsRules(siteUrl());
}
