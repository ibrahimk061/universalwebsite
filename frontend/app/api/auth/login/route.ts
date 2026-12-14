import { readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/auth/login/ {login, password}: signs in; the token goes into the httpOnly auth cookie. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const body = await readJson(request);
  return toResponse(
    await shopFetch(request, "/auth/login", {
      method: "POST",
      body: { login: str(body.login, 191) ?? "", password: str(body.password, 200) ?? "", device_name: "storefront" },
      withAuth: false,
      tokenCookie: "auth",
    }),
  );
}
