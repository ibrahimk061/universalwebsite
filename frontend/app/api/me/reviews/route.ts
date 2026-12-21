import { hasAuthCookie, int, readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/me/reviews/ {product_id, rating, title?, body}: submit a review (hidden until staff approve it). */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  if (!(await hasAuthCookie())) return Response.json({ error: { code: "unauthenticated", message: "Please sign in." } }, { status: 401 });
  const input = await readJson(request);
  // Shape only; Laravel validates the values and decides who may review.
  const body = {
    product_id: int(input.product_id, 1, Number.MAX_SAFE_INTEGER),
    rating: int(input.rating, 1, 5),
    title: str(input.title, 200) || null,
    body: str(input.body, 4000),
  };
  return toResponse(await shopFetch(request, "/me/reviews", { method: "POST", body, requiresAuth: true, withCart: false }));
}
