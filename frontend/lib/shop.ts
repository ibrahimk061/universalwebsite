import "server-only";
import { cookies } from "next/headers";
import { readServerEnv } from "@/lib/env";

/**
 * Backend-for-frontend calls for the cart, checkout and order pages. The
 * browser only talks to this storefront's /api/* routes; the cart token
 * lives in an httpOnly cookie (never readable by page scripts) and is sent
 * to Laravel as X-Cart-Token. The shopper's IP is passed on (with the shared
 * secret) so Laravel's per-IP rate limits count shoppers, not this server.
 */

export const CART_COOKIE = "cart";
const CART_COOKIE_DAYS = 30;

export type ShopResult = { status: number; body: unknown };

function clientIp(request: Request): string | null {
  const header = process.env.CLIENT_IP_HEADER?.toLowerCase() || "x-real-ip";
  const raw = request.headers.get(header);
  if (!raw) return null;
  // x-forwarded-for may hold a list; the proxy in front of us appends the real client last.
  const ip = header === "x-forwarded-for" ? raw.split(",").pop()?.trim() : raw.trim();
  return ip && /^[0-9a-fA-F:.]{3,45}$/.test(ip) ? ip : null;
}

export async function shopFetch(
  request: Request,
  path: string,
  init: { method?: string; body?: unknown; headers?: Record<string, string>; withCart?: boolean } = {},
): Promise<ShopResult> {
  const env = readServerEnv();
  const jar = await cookies();
  const headers = new Headers({ Accept: "application/json", ...init.headers });
  const cartToken = init.withCart === false ? undefined : jar.get(CART_COOKIE)?.value;
  if (cartToken && /^[A-Za-z0-9]{20,100}$/.test(cartToken)) headers.set("X-Cart-Token", cartToken);
  if (env.storefrontSecret !== null) {
    headers.set("X-Storefront-Secret", env.storefrontSecret);
    const ip = clientIp(request);
    if (ip) headers.set("X-Client-IP", ip);
  }
  if (init.body !== undefined) headers.set("Content-Type", "application/json");

  let response: Response;
  try {
    response = await fetch(`${env.apiBaseUrl}${path}`, {
      method: init.method ?? "GET",
      headers,
      body: init.body === undefined ? undefined : JSON.stringify(init.body),
      cache: "no-store",
      signal: AbortSignal.timeout(15000),
    });
  } catch {
    return { status: 503, body: { error: { code: "unavailable", message: "The shop is not reachable right now. Please try again." } } };
  }
  const body: unknown = await response.json().catch(() => null);

  // A new cart's token comes back once: keep it in the cookie and never hand it to the page.
  const data = (body as { data?: { token?: unknown } } | null)?.data;
  if (data && typeof data === "object" && "token" in data) {
    if (typeof data.token === "string" && data.token !== "") {
      jar.set(CART_COOKIE, data.token, {
        httpOnly: true,
        sameSite: "lax",
        secure: env.siteUrl.startsWith("https://"),
        path: "/",
        maxAge: CART_COOKIE_DAYS * 24 * 60 * 60,
      });
    }
    delete (data as { token?: unknown }).token;
  }
  return { status: response.status, body };
}

/**
 * Mutations must come from this site's own pages as JSON (no cross-site
 * form posts). SameSite=Lax cookies already block most CSRF; this closes the rest.
 */
export function sameOriginJson(request: Request): Response | null {
  const { siteUrl } = readServerEnv();
  const origin = request.headers.get("origin");
  const allowed = new Set([new URL(siteUrl).origin, new URL(request.url).origin]);
  if (origin === null || !allowed.has(origin)) {
    return Response.json({ error: { code: "forbidden", message: "Request refused." } }, { status: 403 });
  }
  if (request.method !== "DELETE" && !(request.headers.get("content-type") ?? "").includes("application/json")) {
    return Response.json({ error: { code: "unsupported_media_type", message: "Send JSON." } }, { status: 415 });
  }
  return null;
}

export async function readJson(request: Request): Promise<Record<string, unknown>> {
  const body: unknown = await request.json().catch(() => null);
  return typeof body === "object" && body !== null && !Array.isArray(body) ? (body as Record<string, unknown>) : {};
}

export function toResponse(result: ShopResult): Response {
  return Response.json(result.body ?? { error: { code: "server_error", message: "Something went wrong." } }, {
    status: result.status,
    headers: { "Cache-Control": "no-store" },
  });
}

/** Whole positive integer within bounds, or null. */
export function int(value: unknown, min: number, max: number): number | null {
  return typeof value === "number" && Number.isInteger(value) && value >= min && value <= max ? value : null;
}

export function str(value: unknown, max: number): string | null {
  return typeof value === "string" && value.length <= max ? value : null;
}

export const REFERENCE = /^[A-Z0-9]{1,8}-[A-Z0-9]{4,12}$/;
