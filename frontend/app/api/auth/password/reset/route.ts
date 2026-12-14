import { readJson, sameOriginJson, shopFetch, str, toResponse } from "@/lib/shop";

/** POST /api/auth/password/reset/ {token, email, password, password_confirmation}. Laravel signs out every device. */
export async function POST(request: Request): Promise<Response> {
  const refused = sameOriginJson(request);
  if (refused) return refused;
  const body = await readJson(request);
  return toResponse(
    await shopFetch(request, "/auth/password/reset", {
      method: "POST",
      body: {
        token: str(body.token, 200) ?? "",
        email: str(body.email, 191) ?? "",
        password: str(body.password, 200) ?? "",
        password_confirmation: str(body.password_confirmation, 200) ?? "",
      },
      withAuth: false,
      withCart: false,
    }),
  );
}
