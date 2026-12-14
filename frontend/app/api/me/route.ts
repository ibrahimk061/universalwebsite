import { hasAuthCookie, readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

const SIGNED_OUT = { error: { code: "unauthenticated", message: "Please sign in." } };

/** GET /api/me/: the signed-in customer's profile, or 401. */
export async function GET(request: Request): Promise<Response> {
  if (!(await hasAuthCookie())) return Response.json(SIGNED_OUT, { status: 401, headers: { "Cache-Control": "no-store" } });
  return toResponse(await shopFetch(request, "/me", { requiresAuth: true, withCart: false }));
}

/** PATCH /api/me/ {name?, email?}: phone changes need OTP (D-4) and are not offered. */
export async function PATCH(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  if (!(await hasAuthCookie())) return Response.json(SIGNED_OUT, { status: 401 });
  const body = await readJson(request);
  const patch: Record<string, string | null> = {};
  if ("name" in body) patch.name = str(body.name, 120) ?? "";
  if ("email" in body) patch.email = str(body.email, 191) || null;
  return toResponse(await shopFetch(request, "/me", { method: "PATCH", body: patch, requiresAuth: true, withCart: false }));
}
