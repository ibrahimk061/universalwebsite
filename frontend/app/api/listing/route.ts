import { getCategory, getListing } from "@/lib/catalog";
import { apiQuery, parseListing } from "@/lib/listing";

const SEGMENT = /^[a-z0-9][a-z0-9-]{0,190}$/;

/**
 * GET /api/listing/?category=baby/clothing&brand=…&sort=…&page=2
 * Filtered or later pages of a category, for the listing on category pages.
 * Only filters the category offers are passed on; results are cached.
 */
export async function GET(request: Request): Promise<Response> {
  const url = new URL(request.url);
  const path = (url.searchParams.get("category") ?? "").toLowerCase();
  const segments = path.split("/");
  if (segments.length > 3 || !segments.every((s) => SEGMENT.test(s))) {
    return Response.json({ error: { code: "not_found", message: "Unknown category." } }, { status: 404 });
  }
  const category = await getCategory(path);
  if (category === null) {
    return Response.json({ error: { code: "not_found", message: "Unknown category." } }, { status: 404 });
  }
  const sp: Record<string, string[]> = {};
  for (const [key, value] of url.searchParams) (sp[key] ??= []).push(value);
  const query = parseListing(sp, category.filters.attributes.map((a) => a.slug));
  const page = await getListing(apiQuery(category.path, query));
  if (page === null) {
    return Response.json({ error: { code: "not_found", message: "Unknown category." } }, { status: 404 });
  }
  return Response.json(
    { data: page.data, meta: { current_page: page.meta.current_page, last_page: page.meta.last_page, per_page: page.meta.per_page, total: page.meta.total } },
    { headers: { "Cache-Control": "public, max-age=60" } },
  );
}
