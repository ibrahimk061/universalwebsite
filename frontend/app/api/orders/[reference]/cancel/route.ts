import { readJson, REFERENCE, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/orders/{reference}/cancel/?t=… — customer cancel, only while Pending (D-8; Laravel enforces it). */
export async function POST(request: Request, { params }: RouteContext<"/api/orders/[reference]/cancel">): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const reference = (await params).reference.toUpperCase();
  const token = new URL(request.url).searchParams.get("t") ?? "";
  if (!REFERENCE.test(reference) || !/^[A-Za-z0-9]{20,100}$/.test(token)) {
    return Response.json({ error: { code: "not_found", message: "Order not found." } }, { status: 404 });
  }
  const reason = str((await readJson(request)).reason, 200) || null;
  return toResponse(await shopFetch(request, `/orders/${reference}/cancel?t=${encodeURIComponent(token)}`, { method: "POST", body: { reason } }));
}
