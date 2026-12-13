import {
  isSearchable,
  parseSearch,
  PER_PAGE_SEARCH,
  searchQueryString,
} from "@/lib/search";
import { shopFetch, toResponse } from "@/lib/shop";

/**
 * GET /api/search/?q=romper&sort=…&in_stock=1&page=2 → Laravel GET /search.
 * Not cached: Laravel rate-limits search per shopper (IP forwarded by shopFetch).
 */
export async function GET(request: Request): Promise<Response> {
  const query = parseSearch(new URL(request.url).searchParams);
  if (!isSearchable(query.q)) {
    return Response.json(
      {
        error: {
          code: "validation_failed",
          message: "Type at least 2 characters.",
        },
      },
      { status: 422 },
    );
  }
  const result = await shopFetch(
    request,
    `/search?${searchQueryString(query)}&per_page=${PER_PAGE_SEARCH}`,
    { withCart: false },
  );
  return toResponse(result);
}
