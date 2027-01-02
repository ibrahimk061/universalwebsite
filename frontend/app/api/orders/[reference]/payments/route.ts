import { REFERENCE, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";

/** POST /api/orders/{reference}/payments/?t=… — start (or retry) the bKash/Nagad payment; answers the gateway page URL. */
export async function POST(request: Request, { params }: RouteContext<"/api/orders/[reference]/payments">): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const reference = (await params).reference.toUpperCase();
  const token = new URL(request.url).searchParams.get("t") ?? "";
  if (!REFERENCE.test(reference) || (token !== "" && !/^[A-Za-z0-9]{20,100}$/.test(token))) {
    return Response.json({ error: { code: "not_found", message: "Order not found." } }, { status: 404 });
  }
  const query = token === "" ? "" : `?t=${encodeURIComponent(token)}`;
  return toResponse(await shopFetch(request, `/orders/${reference}/payments${query}`, { method: "POST", body: {} }));
}
