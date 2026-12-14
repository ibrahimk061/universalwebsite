import { readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/auth/register/ {name, phone, email?, password, password_confirmation}: creates the account and signs in. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const body = await readJson(request);
  return toResponse(
    await shopFetch(request, "/auth/register", {
      method: "POST",
      body: {
        name: str(body.name, 120) ?? "",
        phone: str(body.phone, 20) ?? "",
        email: str(body.email, 191) || null,
        password: str(body.password, 200) ?? "",
        password_confirmation: str(body.password_confirmation, 200) ?? "",
        device_name: "storefront",
      },
      withAuth: false,
      tokenCookie: "auth",
    }),
  );
}
