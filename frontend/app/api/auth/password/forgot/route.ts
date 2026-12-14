import { readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/auth/password/forgot/ {email}: always the same answer (no account enumeration). */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const body = await readJson(request);
  return toResponse(await shopFetch(request, "/auth/password/forgot", { method: "POST", body: { email: str(body.email, 191) ?? "" }, withAuth: false, withCart: false }));
}
