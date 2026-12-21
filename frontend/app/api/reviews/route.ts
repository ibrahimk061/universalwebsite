import { getReviews } from "@/lib/catalog";

const SLUG = /^[a-z0-9][a-z0-9-]{0,190}$/;

/** GET /api/reviews/?product=soft-romper&page=2: later pages of a product's approved reviews (cached). */
export async function GET(request: Request): Promise<Response> {
  const url = new URL(request.url);
  const slug = (url.searchParams.get("product") ?? "").toLowerCase();
  const raw = url.searchParams.get("page") ?? "1";
  const page = /^\d{1,3}$/.test(raw) ? Math.max(1, Number(raw)) : 1;
  const result = SLUG.test(slug) ? await getReviews(slug, page) : null;
  if (result === null) return Response.json({ error: { code: "not_found", message: "Unknown product." } }, { status: 404 });
  return Response.json(result, { headers: { "Cache-Control": "public, max-age=60" } });
}
