import { shopFetch, toResponse } from "@/lib/shop";

/** GET /api/cart/ — the shopper's cart with server-computed totals. */
export async function GET(request: Request): Promise<Response> {
  return toResponse(await shopFetch(request, "/cart"));
}
