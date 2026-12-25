import { hasAuthCookie, int, readJson, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";

const SIGNED_OUT = { error: { code: "unauthenticated", message: "Please sign in." } };

/** GET /api/me/wishlist/: the signed-in customer's saved products (product cards). */
export async function GET(request: Request): Promise<Response> {
  if (!(await hasAuthCookie())) return Response.json(SIGNED_OUT, { status: 401, headers: { "Cache-Control": "no-store" } });
  return toResponse(await shopFetch(request, "/me/wishlist", { requiresAuth: true, withCart: false }));
}

/** POST /api/me/wishlist/ {product_id}: save a product. Returns the saved ids. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  if (!(await hasAuthCookie())) return Response.json(SIGNED_OUT, { status: 401 });
  const input = await readJson(request);
  const body = { product_id: int(input.product_id, 1, Number.MAX_SAFE_INTEGER) };
  return toResponse(await shopFetch(request, "/me/wishlist", { method: "POST", body, requiresAuth: true, withCart: false }));
}
