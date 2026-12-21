import "server-only";
import { cookies } from "next/headers";
import { readServerEnv } from "@/lib/env";

/**
 * Backend-for-frontend calls for the cart, checkout and order pages. The
 * browser only talks to this storefront's /api/* routes; the cart token
 * lives in an httpOnly cookie (never readable by page scripts) and is sent
 * to Laravel as X-Cart-Token. A signed-in customer's API token lives in the
 * httpOnly "auth" cookie and is sent as a Bearer token. The shopper's IP is
 * passed on (with the shared secret) so Laravel's per-IP rate limits count
 * shoppers, not this server.
 */

export const CART_COOKIE = "cart";
export const AUTH_COOKIE = "auth";
const CART_COOKIE_DAYS = 30;
const AUTH_TOKEN = /^[A-Za-z0-9_|]{20,200}$/;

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
  init: {
    method?: string;
    body?: unknown;
    headers?: Record<string, string>;
    withCart?: boolean;
    /** Send the signed-in customer's token (default true). */
    withAuth?: boolean;
    /** Which cookie a `data.token` in the response belongs to (default the cart). */
    tokenCookie?: "cart" | "auth";
    /** Account calls: a 401 is the answer, no guest retry. */
    requiresAuth?: boolean;
  } = {},
): Promise<ShopResult> {
  const env = readServerEnv();
  const jar = await cookies();
  const headers = new Headers({ Accept: "application/json", ...init.headers });
  const cartToken = init.withCart === false ? undefined : jar.get(CART_COOKIE)?.value;
  if (cartToken && /^[A-Za-z0-9]{20,100}$/.test(cartToken)) headers.set("X-Cart-Token", cartToken);
  const authToken = init.withAuth === false ? undefined : jar.get(AUTH_COOKIE)?.value;
  const sentAuth = authToken !== undefined && AUTH_TOKEN.test(authToken);
  if (sentAuth) headers.set("Authorization", `Bearer ${authToken}`);
  if (env.storefrontSecret !== null) {
    headers.set("X-Storefront-Secret", env.storefrontSecret);
    const ip = clientIp(request);
    if (ip) headers.set("X-Client-IP", ip);
  }
  const multipart = init.body instanceof FormData;
  if (init.body !== undefined && !multipart) headers.set("Content-Type", "application/json");

  let response: Response;
  try {
    response = await fetch(`${env.apiBaseUrl}${path}`, {
      method: init.method ?? "GET",
      headers,
      body: init.body === undefined ? undefined : multipart ? (init.body as FormData) : JSON.stringify(init.body),
      cache: "no-store",
      signal: AbortSignal.timeout(multipart ? 60000 : 15000),
    });
  } catch {
    return { status: 503, body: { error: { code: "unavailable", message: "The shop is not reachable right now. Please try again." } } };
  }
  // An expired or revoked sign-in: forget it and carry on as a guest (the cart must keep working).
  if (response.status === 401 && sentAuth) {
    jar.delete(AUTH_COOKIE);
    if (!init.requiresAuth) return shopFetch(request, path, { ...init, withAuth: false });
  }
  const body: unknown = await response.json().catch(() => null);

  // Tokens come back once: keep them in httpOnly cookies and never hand them to the page.
  const data = (body as { data?: { token?: unknown; expires_in_minutes?: unknown } } | null)?.data;
  if (data && typeof data === "object" && "token" in data) {
    if (typeof data.token === "string" && data.token !== "") {
      const auth = init.tokenCookie === "auth";
      const minutes = typeof data.expires_in_minutes === "number" && data.expires_in_minutes > 0 ? data.expires_in_minutes : 60 * 24 * 30;
      jar.set(auth ? AUTH_COOKIE : CART_COOKIE, data.token, {
        httpOnly: true,
        sameSite: "lax",
        secure: env.siteUrl.startsWith("https://"),
        path: "/",
        maxAge: auth ? minutes * 60 : CART_COOKIE_DAYS * 24 * 60 * 60,
      });
    }
    delete (data as { token?: unknown }).token;
  }
  return { status: response.status, body };
}

/** Whether this browser holds a sign-in cookie (not whether it is still valid). */
export async function hasAuthCookie(): Promise<boolean> {
  return (await cookies()).has(AUTH_COOKIE);
}

export async function clearAuthCookie(): Promise<void> {
  (await cookies()).delete(AUTH_COOKIE);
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

/** Same origin check as sameOriginJson, for photo uploads sent as multipart/form-data. */
export function sameOriginMultipart(request: Request): Response | null {
  const { siteUrl } = readServerEnv();
  const origin = request.headers.get("origin");
  if (origin === null || !new Set([new URL(siteUrl).origin, new URL(request.url).origin]).has(origin)) {
    return Response.json({ error: { code: "forbidden", message: "Request refused." } }, { status: 403 });
  }
  if (!(request.headers.get("content-type") ?? "").includes("multipart/form-data")) {
    return Response.json({ error: { code: "unsupported_media_type", message: "Send multipart/form-data." } }, { status: 415 });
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
