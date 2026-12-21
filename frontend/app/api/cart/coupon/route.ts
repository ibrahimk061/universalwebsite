import { readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/cart/coupon/ {code} — Laravel checks every rule and returns the re-priced cart (D-7). */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const code = str((await readJson(request)).code, 40);
  if (code === "") {
    return Response.json({ error: { code: "validation_failed", message: "Enter a coupon code.", fields: { code: ["Enter a coupon code."] } } }, { status: 422 });
  }
  return toResponse(await shopFetch(request, "/cart/coupon", { method: "POST", body: { code } }));
}

/** DELETE /api/cart/coupon/ — remove the coupon. */
export async function DELETE(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  return toResponse(await shopFetch(request, "/cart/coupon", { method: "DELETE" }));
}
