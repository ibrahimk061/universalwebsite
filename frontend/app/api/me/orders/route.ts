import { hasAuthCookie, shopFetch, toResponse } from "@/lib/shop";

/** GET /api/me/orders/?page=2: the signed-in customer's orders. */
export async function GET(request: Request): Promise<Response> {
  if (!(await hasAuthCookie())) return Response.json({ error: { code: "unauthenticated", message: "Please sign in." } }, { status: 401 });
  const raw = new URL(request.url).searchParams.get("page") ?? "1";
  const page = /^\d{1,4}$/.test(raw) ? Math.max(1, Number(raw)) : 1;
  return toResponse(await shopFetch(request, `/me/orders?page=${page}`, { requiresAuth: true, withCart: false }));
}
