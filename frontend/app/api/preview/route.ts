import { draftMode } from "next/headers";
import { redirect } from "next/navigation";
import { ApiError, apiFetch } from "@/lib/api/client";
import { readServerEnv } from "@/lib/env";

/**
 * GET /api/preview/?token=… — opened by Appearance → "Preview draft".
 * Laravel checks the signed, one-hour token; only then is draft mode
 * switched on for this browser. Always lands on "/" (no user-supplied
 * redirect target, so this cannot be used as an open redirect).
 */
export async function GET(request: Request): Promise<Response> {
  const token = new URL(request.url).searchParams.get("token") ?? "";
  if (!/^\d{10}\.[0-9a-f]{64}$/.test(token)) {
    return new Response("This preview link is not valid. Open a new preview from the admin.", { status: 400 });
  }
  if (readServerEnv().storefrontSecret === null) {
    return new Response("Preview is not set up: STOREFRONT_SECRET is missing on the storefront.", { status: 503 });
  }
  try {
    await apiFetch(`/appearance?preview=${encodeURIComponent(token)}`, { cache: "no-store" });
  } catch (error) {
    const expired = error instanceof ApiError && error.status === 403;
    return new Response(
      expired ? "This preview link has expired. Open a new preview from the admin." : "Preview is unavailable right now.",
      { status: expired ? 403 : 502 },
    );
  }

  (await draftMode()).enable();
  redirect("/");
}
