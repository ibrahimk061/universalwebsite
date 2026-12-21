import { REFERENCE, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";

/** POST /api/orders/{reference}/purchase-sent/?t=… — the browser sent `purchase`; never fire it again (TRACKING §3). */
export async function POST(request: Request, { params }: RouteContext<"/api/orders/[reference]/purchase-sent">): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const reference = (await params).reference.toUpperCase();
  const token = new URL(request.url).searchParams.get("t") ?? "";
  if (!REFERENCE.test(reference) || (token !== "" && !/^[A-Za-z0-9]{20,100}$/.test(token))) {
    return Response.json({ error: { code: "not_found", message: "Order not found." } }, { status: 404 });
  }
  const query = token === "" ? "" : `?t=${encodeURIComponent(token)}`;
  return toResponse(await shopFetch(request, `/orders/${reference}/tracking/purchase-sent${query}`, { method: "POST", body: {} }));
}
