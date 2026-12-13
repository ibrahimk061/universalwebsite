import { revalidateTag } from "next/cache";
import { CACHE_TAGS, type CacheTag } from "@/lib/appearance";
import { readServerEnv } from "@/lib/env";
import { secretMatches } from "@/lib/secret";

/**
 * POST /api/revalidate/ — called by Laravel after Appearance → Publish
 * (header X-Revalidate-Secret = STOREFRONT_SECRET, body {"tags": [...]}).
 * Only known tags are accepted. The data is dropped at once, so the next
 * visitor sees the published change.
 */
export async function POST(request: Request): Promise<Response> {
  if (!secretMatches(request.headers.get("x-revalidate-secret"), readServerEnv().storefrontSecret)) {
    return Response.json({ error: { code: "unauthorized", message: "Invalid secret." } }, { status: 401 });
  }
  const body: unknown = await request.json().catch(() => null);
  const requested = typeof body === "object" && body !== null && Array.isArray((body as { tags?: unknown }).tags)
    ? ((body as { tags: unknown[] }).tags)
    : [];
  const tags = requested.filter((tag): tag is CacheTag => (CACHE_TAGS as readonly unknown[]).includes(tag));
  if (tags.length === 0) {
    return Response.json({ error: { code: "validation_failed", message: "No known tags given." } }, { status: 422 });
  }
  for (const tag of tags) {
    revalidateTag(tag, { expire: 0 });
  }
  return Response.json({ data: { revalidated: tags } });
}
