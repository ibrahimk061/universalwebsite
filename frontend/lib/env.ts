import "server-only";

/**
 * Server-side configuration. Read from environment variables so the same
 * build can serve any store (see docs/THEME_SYSTEM.md). Never put secrets in
 * NEXT_PUBLIC_* variables.
 */
export type ServerEnv = {
  apiBaseUrl: string;
  storeName: string;
  siteIndexable: boolean;
};

export function readServerEnv(source: Record<string, string | undefined> = process.env): ServerEnv {
  const apiBaseUrl = source.API_BASE_URL ?? "http://localhost:8000/api/v1";
  try {
    new URL(apiBaseUrl);
  } catch {
    throw new Error("API_BASE_URL must be an absolute URL");
  }

  return {
    apiBaseUrl: apiBaseUrl.replace(/\/+$/, ""),
    storeName: source.STORE_NAME?.trim() || "Store",
    // Indexing stays off until a store is ready to launch.
    siteIndexable: source.SITE_INDEXABLE === "true",
  };
}
