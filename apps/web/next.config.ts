import type { NextConfig } from "next";
import { edgeHeaders, securityHeaders, serviceWorkerHeaders } from "./src/lib/edge/policy";

const nextConfig: NextConfig = {
  // The server's image (deploy/web.Dockerfile) sets NEXT_OUTPUT_STANDALONE=1: a self-contained
  // .next/standalone with its own server.js. Off elsewhere, as it needs symlinks on Windows.
  output: process.env.NEXT_OUTPUT_STANDALONE === "1" ? "standalone" : undefined,
  cacheComponents: true,
  // How long the edge may keep each page (K-3-18): CDN-Cache-Control, for pages only, never for
  // React Server Components answers (src/lib/edge/policy.ts). The service worker is never kept (K-4-13).
  // Security headers on everything first (12 §1.6), so the service worker's own policy wins for /sw.js.
  async headers() {
    return [...securityHeaders(process.env.NEXT_PUBLIC_API_URL), ...edgeHeaders(), ...serviceWorkerHeaders()];
  },
  // No "X-Powered-By: Next.js".
  poweredByHeader: false,
  partialPrefetching: true,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
