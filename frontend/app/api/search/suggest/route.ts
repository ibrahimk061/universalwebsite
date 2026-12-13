import { cleanTerm, isSearchable } from "@/lib/search";
import { shopFetch, toResponse } from "@/lib/shop";

/** GET /api/search/suggest/?q=rom → Laravel GET /search/suggest (max 8 categories and products). */
export async function GET(request: Request): Promise<Response> {
  const q = cleanTerm(new URL(request.url).searchParams.get("q") ?? "");
  if (!isSearchable(q))
    return Response.json(
      { data: [] },
      { headers: { "Cache-Control": "no-store" } },
    );
  return toResponse(
    await shopFetch(request, `/search/suggest?q=${encodeURIComponent(q)}`, {
      withCart: false,
    }),
  );
}
