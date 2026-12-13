import "server-only";

/**
 * Server-side configuration. Read from environment variables so the same
 * build can serve any store (see docs/THEME_SYSTEM.md). Never put secrets in
 * NEXT_PUBLIC_* variables.
 */
export type ServerEnv = {
  apiBaseUrl: string;
  /** Public origin of this storefront, no trailing slash. Used for canonical URLs. */
  siteUrl: string;
  /** Fallback until GET /appearance answers (the API's store name wins). */
  storeName: string;
  siteIndexable: boolean;
  /**
   * Server-to-server secret shared with Laravel (STOREFRONT_SECRET). Used to
   * read the draft while previewing and to accept revalidation calls. Null
   * when unset or shorter than 32 characters, which disables both.
   */
  storefrontSecret: string | null;
};

function absoluteUrl(value: string, name: string): string {
  try {
    new URL(value);
  } catch {
    throw new Error(`${name} must be an absolute URL`);
  }
  return value.replace(/\/+$/, "");
}

export function readServerEnv(source: Record<string, string | undefined> = process.env): ServerEnv {
  const secret = source.STOREFRONT_SECRET?.trim() ?? "";

  return {
    apiBaseUrl: absoluteUrl(source.API_BASE_URL ?? "http://localhost:8000/api/v1", "API_BASE_URL"),
    siteUrl: absoluteUrl(source.SITE_URL ?? "http://localhost:3000", "SITE_URL"),
    storeName: source.STORE_NAME?.trim() || "Store",
    // Indexing stays off until a store is ready to launch.
    siteIndexable: source.SITE_INDEXABLE === "true",
    storefrontSecret: secret.length >= 32 ? secret : null,
  };
}
