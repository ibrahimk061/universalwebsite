import { REFERENCE, sameOriginMultipart, shopFetch, toResponse } from "@/lib/shop";

const MAX_PHOTOS = 3;
const MAX_PHOTO_BYTES = 5 * 1024 * 1024;
const PHOTO_TYPES = new Set(["image/jpeg", "image/png", "image/webp"]);

function invalid(field: string, message: string): Response {
  return Response.json({ error: { code: "validation_failed", message, fields: { [field]: [message] } } }, { status: 422 });
}

/**
 * POST /api/orders/{reference}/returns/?t=… — customer return request (D-9) with 1–3 photos.
 * Only the expected fields are passed on; Laravel checks the window, quantities and files again.
 */
export async function POST(request: Request, { params }: RouteContext<"/api/orders/[reference]/returns">): Promise<Response> {
  const refused = sameOriginMultipart(request);
  if (refused) return refused;
  const reference = (await params).reference.toUpperCase();
  const token = new URL(request.url).searchParams.get("t") ?? "";
  if (!REFERENCE.test(reference) || (token !== "" && !/^[A-Za-z0-9]{20,100}$/.test(token))) {
    return Response.json({ error: { code: "not_found", message: "Order not found." } }, { status: 404 });
  }
  if (Number(request.headers.get("content-length") ?? 0) > MAX_PHOTOS * MAX_PHOTO_BYTES + 100_000) {
    return invalid("photos", "The photos are too large. Each photo can be up to 5 MB.");
  }
  const form = await request.formData().catch(() => null);
  if (form === null) return invalid("photos", "We couldn’t read the upload. Please try again.");

  const out = new FormData();
  out.set("reason", String(form.get("reason") ?? "").slice(0, 40));
  out.set("details", String(form.get("details") ?? "").slice(0, 1000));
  for (let i = 0; i < 50; i++) {
    const id = form.get(`items[${i}][order_item_id]`);
    const qty = form.get(`items[${i}][quantity]`);
    if (id === null || qty === null) break;
    out.set(`items[${i}][order_item_id]`, String(id).replace(/\D/g, "").slice(0, 12));
    out.set(`items[${i}][quantity]`, String(qty).replace(/\D/g, "").slice(0, 3));
  }
  const photos = form.getAll("photos[]").filter((p): p is File => p instanceof File && p.size > 0);
  if (photos.length === 0 || photos.length > MAX_PHOTOS) return invalid("photos", `Add 1 to ${MAX_PHOTOS} photos of the item.`);
  for (const photo of photos) {
    if (!PHOTO_TYPES.has(photo.type)) return invalid("photos", "Photos must be JPG, PNG or WebP.");
    if (photo.size > MAX_PHOTO_BYTES) return invalid("photos", "Each photo can be up to 5 MB.");
    out.append("photos[]", photo, photo.name.replace(/[^\w.-]/g, "_").slice(-80) || "photo.jpg");
  }

  const query = token === "" ? "" : `?t=${encodeURIComponent(token)}`;
  return toResponse(await shopFetch(request, `/orders/${reference}/returns${query}`, { method: "POST", body: out }));
}
