import { int, readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/**
 * POST /api/orders/ — place an order from the cart (COD, or bKash/Nagad). Only the shopper's
 * details, address, delivery option and the total they saw are sent;
 * Laravel re-prices everything and refuses if the total changed.
 * The Idempotency-Key makes a retried click return the same order.
 */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const key = request.headers.get("idempotency-key") ?? "";
  if (!/^[A-Za-z0-9-]{16,100}$/.test(key)) {
    return Response.json({ error: { code: "idempotency_key_required", message: "Please try again." } }, { status: 400 });
  }
  const body = await readJson(request);
  const customer = (body.customer ?? {}) as Record<string, unknown>;
  const address = (body.address ?? {}) as Record<string, unknown>;
  return toResponse(
    await shopFetch(request, "/orders", {
      method: "POST",
      headers: { "Idempotency-Key": key },
      body: {
        customer: { name: str(customer.name, 120), phone: str(customer.phone, 20), email: str(customer.email, 191) || null },
        address: {
          district: str(address.district, 64),
          police_station: str(address.police_station, 64),
          address_line: str(address.address_line, 255),
          landmark: str(address.landmark, 255) || null,
        },
        shipping_method_id: int(body.shipping_method_id, 1, Number.MAX_SAFE_INTEGER),
        payment_method: ["bkash", "nagad"].includes(String(body.payment_method)) ? String(body.payment_method) : "cod",
        payment_plan: body.payment_plan === "advance" || body.payment_plan === "full" ? body.payment_plan : null,
        customer_note: str(body.customer_note, 500) || null,
        expected_total: int(body.expected_total, 0, Number.MAX_SAFE_INTEGER),
      },
    }),
  );
}
