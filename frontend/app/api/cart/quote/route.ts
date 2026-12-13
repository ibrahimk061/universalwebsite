import { int, readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/cart/quote/ {district, police_station, shipping_method_id} — full checkout quote from the server. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const body = await readJson(request);
  return toResponse(
    await shopFetch(request, "/cart/validate", {
      method: "POST",
      body: {
        district: str(body.district, 64) || null,
        police_station: str(body.police_station, 64) || null,
        shipping_method_id: int(body.shipping_method_id, 1, Number.MAX_SAFE_INTEGER),
      },
    }),
  );
}
