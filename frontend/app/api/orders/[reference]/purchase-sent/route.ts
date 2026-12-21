import { cookies } from "next/headers";
import { REFERENCE, sameOriginJson, shopFetch, toResponse } from "@/lib/shop";
import { trackingIds } from "@/lib/tracking/server-ids";

/**
 * POST /api/orders/{reference}/purchase-sent/?t=… — the browser sent `purchase` (only after the
 * shopper accepted cookies); never fire it again (TRACKING §3). Also passes the first-party
 * GA / Meta cookie ids and user agent so the server-side events match the browser ones.
 */
export async function POST(request: Request, { params }: RouteContext<"/api/orders/[reference]/purchase-sent">): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const reference = (await params).reference.toUpperCase();
  const token = new URL(request.url).searchParams.get("t") ?? "";
  if (!REFERENCE.test(reference) || (token !== "" && !/^[A-Za-z0-9]{20,100}$/.test(token))) {
    return Response.json({ error: { code: "not_found", message: "Order not found." } }, { status: 404 });
  }
  const jar = await cookies();
  const body = {
    ...trackingIds({ ga: jar.get("_ga")?.value, fbp: jar.get("_fbp")?.value, fbc: jar.get("_fbc")?.value }),
    user_agent: (request.headers.get("user-agent") ?? "").slice(0, 500) || null,
  };
  const query = token === "" ? "" : `?t=${encodeURIComponent(token)}`;
  return toResponse(await shopFetch(request, `/orders/${reference}/tracking/purchase-sent${query}`, { method: "POST", body }));
}
