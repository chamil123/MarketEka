import type { NextConfig } from "next";

// INLINE_CSS=1 puts the (small, Tailwind) stylesheet into the HTML instead of a
// render-blocking <link>. The spike measures both.
const nextConfig: NextConfig = {
  // Prototype: the real site picks the language from a cookie or Accept-Language.
  async redirects() {
    return [{ source: "/", destination: "/si", permanent: false }];
  },
  cacheComponents: true,
  partialPrefetching: true,
  experimental: {
    inlineCss: process.env.INLINE_CSS === "1",
  },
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
