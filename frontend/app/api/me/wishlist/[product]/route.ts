import { hasAuthCookie, int, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";

/** DELETE /api/me/wishlist/{product}/: remove a saved product. Returns the saved ids. */
export async function DELETE(request: Request, { params }: { params: Promise<{ product: string }> }): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  if (!(await hasAuthCookie())) return Response.json({ error: { code: "unauthenticated", message: "Please sign in." } }, { status: 401 });
  const id = int(Number((await params).product), 1, Number.MAX_SAFE_INTEGER);
  if (id === null) return Response.json({ error: { code: "not_found", message: "Not found." } }, { status: 404 });
  return toResponse(await shopFetch(request, `/me/wishlist/${id}`, { method: "DELETE", requiresAuth: true, withCart: false }));
}
