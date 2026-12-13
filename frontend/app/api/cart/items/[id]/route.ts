import { int, readJson, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";

function itemId(raw: string): number | null {
  return /^\d{1,12}$/.test(raw) ? Number(raw) : null;
}

/** PATCH /api/cart/items/{id}/ {quantity} */
export async function PATCH(request: Request, { params }: RouteContext<"/api/cart/items/[id]">): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const id = itemId((await params).id);
  const quantity = int((await readJson(request)).quantity, 1, 999);
  if (id === null || quantity === null) {
    return Response.json({ error: { code: "validation_failed", message: "Enter a valid quantity." } }, { status: 422 });
  }
  return toResponse(await shopFetch(request, `/cart/items/${id}`, { method: "PATCH", body: { quantity } }));
}

/** DELETE /api/cart/items/{id}/ */
export async function DELETE(request: Request, { params }: RouteContext<"/api/cart/items/[id]">): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const id = itemId((await params).id);
  if (id === null) return Response.json({ error: { code: "not_found", message: "Item not found." } }, { status: 404 });
  return toResponse(await shopFetch(request, `/cart/items/${id}`, { method: "DELETE" }));
}
