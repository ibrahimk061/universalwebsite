import { REFERENCE, shopFetch, toResponse } from "@/lib/shop";

/** GET /api/orders/{reference}/?t=… — order status. Without `t`, only the signed-in customer's own orders are found. */
export async function GET(request: Request, { params }: RouteContext<"/api/orders/[reference]">): Promise<Response> {
  const reference = (await params).reference.toUpperCase();
  const token = new URL(request.url).searchParams.get("t") ?? "";
  if (!REFERENCE.test(reference) || (token !== "" && !/^[A-Za-z0-9]{20,100}$/.test(token))) {
    return Response.json({ error: { code: "not_found", message: "Order not found." } }, { status: 404 });
  }
  const query = token === "" ? "" : `?t=${encodeURIComponent(token)}`;
  return toResponse(await shopFetch(request, `/orders/${reference}${query}`));
}
