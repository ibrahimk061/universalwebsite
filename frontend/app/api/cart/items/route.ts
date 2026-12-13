import { int, readJson, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";

/** POST /api/cart/items/ {variant_id, quantity} — prices are never taken from the browser. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const body = await readJson(request);
  const variantId = int(body.variant_id, 1, Number.MAX_SAFE_INTEGER);
  const quantity = int(body.quantity, 1, 999);
  if (variantId === null || quantity === null) {
    return Response.json({ error: { code: "validation_failed", message: "Choose an option and a quantity." } }, { status: 422 });
  }
  return toResponse(await shopFetch(request, "/cart/items", { method: "POST", body: { variant_id: variantId, quantity } }));
}
