import { hasAuthCookie, shopFetch, toResponse } from "@/lib/shop";

/** GET /api/me/reviewable/: delivered products the signed-in customer can still review. */
export async function GET(request: Request): Promise<Response> {
  if (!(await hasAuthCookie())) return Response.json({ error: { code: "unauthenticated", message: "Please sign in." } }, { status: 401 });
  return toResponse(await shopFetch(request, "/me/reviewable", { requiresAuth: true, withCart: false }));
}
