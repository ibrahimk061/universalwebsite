import type { NextConfig } from "next";

/**
 * Hosts next/image may optimise: the API's own host (media library files are
 * served from Laravel storage) plus any CDN listed in IMAGE_HOSTS
 * (comma-separated origins, e.g. "https://cdn.example.com").
 */
function imagePatterns(): URL[] {
  const origins = [process.env.API_BASE_URL ?? "http://localhost:8000/api/v1", ...(process.env.IMAGE_HOSTS ?? "").split(",")]
    .map((value) => value.trim())
    .filter((value) => value !== "");
  const patterns = new Set<string>();
  for (const value of origins) {
    try {
      patterns.add(`${new URL(value).origin}/**`);
    } catch {
      throw new Error(`IMAGE_HOSTS / API_BASE_URL contains an invalid URL: ${value}`);
    }
  }
  return [...patterns].map((pattern) => new URL(pattern));
}

/** Baseline browser security headers (pre-launch review 2027-01-02). No script CSP: GTM/Pixel and the theme init script are inline; frame-ancestors stops clickjacking. Browsers ignore HSTS over plain http, so local runs are unaffected. */
const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "X-Frame-Options", value: "SAMEORIGIN" },
  { key: "Content-Security-Policy", value: "frame-ancestors 'self'" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=()" },
  { key: "Strict-Transport-Security", value: "max-age=31536000" },
];

const nextConfig: NextConfig = {
  poweredByHeader: false,
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
  // Release builds for cPanel / plain Node hosting (docs/DEPLOY_CPANEL.md): a self-contained
  // server.js with only the node_modules it needs. Local dev and CI keep the normal build.
  output: process.env.NEXT_OUTPUT === "standalone" ? "standalone" : undefined,
  cacheComponents: true,
  partialPrefetching: true,
  // Store URLs end with "/" (docs/API_CONTRACT.md: /baby/, /cotton-romper/).
  trailingSlash: true,
  images: {
    remotePatterns: imagePatterns(),
    // Local development serves images from localhost, which the optimiser refuses; set IMAGE_OPTIMIZATION=false there.
    unoptimized: process.env.IMAGE_OPTIMIZATION === "false",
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
