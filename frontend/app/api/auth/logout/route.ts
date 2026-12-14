import { clearAuthCookie, hasAuthCookie, sameOriginJson, shopFetch } from "@/lib/shop";

/** POST /api/auth/logout/: revokes this browser's token in Laravel and drops the cookie. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  if (await hasAuthCookie()) await shopFetch(request, "/auth/logout", { method: "POST", requiresAuth: true });
  await clearAuthCookie();
  return new Response(null, { status: 204, headers: { "Cache-Control": "no-store" } });
}
