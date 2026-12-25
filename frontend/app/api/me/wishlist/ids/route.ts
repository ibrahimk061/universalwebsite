import { hasAuthCookie, shopFetch, toResponse } from "@/lib/shop";

/** GET /api/me/wishlist/ids/: ids of saved products, so hearts can show filled. 401 for guests (no Laravel call). */
export async function GET(request: Request): Promise<Response> {
  if (!(await hasAuthCookie())) {
    return Response.json({ error: { code: "unauthenticated", message: "Please sign in." } }, { status: 401, headers: { "Cache-Control": "no-store" } });
  }
  return toResponse(await shopFetch(request, "/me/wishlist/ids", { requiresAuth: true, withCart: false }));
}
