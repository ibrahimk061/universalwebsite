import type { ApiErrorEnvelope } from "@/lib/api/types";

/** Browser helpers for the storefront's own /api/* routes (never Laravel directly). */

export const CART_EVENT = "cart:changed";

export type ApiResult<T> = { ok: true; data: T } | { ok: false; status: number; error: ApiErrorEnvelope["error"] };

export async function call<T>(path: string, init: { method?: string; body?: unknown; headers?: Record<string, string> } = {}): Promise<ApiResult<T>> {
  try {
    const res = await fetch(path, {
      method: init.method ?? "GET",
      // FormData (file uploads) sets its own multipart Content-Type with the boundary.
      headers: { Accept: "application/json", ...(init.body !== undefined && !(init.body instanceof FormData) ? { "Content-Type": "application/json" } : {}), ...init.headers },
      body: init.body === undefined ? undefined : init.body instanceof FormData ? init.body : JSON.stringify(init.body),
      cache: "no-store",
    });
    const json: unknown = await res.json().catch(() => null);
    if (res.ok) return { ok: true, data: (json as { data: T }).data };
    const error = (json as ApiErrorEnvelope | null)?.error ?? { code: "server_error", message: "Something went wrong. Please try again." };
    return { ok: false, status: res.status, error };
  } catch {
    return { ok: false, status: 0, error: { code: "network", message: "You seem to be offline. Please check your connection and try again." } };
  }
}

/** Tell the header badge (and other open views) that the cart changed. */
export function announceCart(count: number): void {
  window.dispatchEvent(new CustomEvent<number>(CART_EVENT, { detail: count }));
}

export function itemCount(items: { quantity: number }[]): number {
  return items.reduce((sum, item) => sum + item.quantity, 0);
}

/** First validation message for a field (Laravel `fields`), if any. */
export function fieldError(error: ApiErrorEnvelope["error"] | null, field: string): string | null {
  return error?.fields?.[field]?.[0] ?? null;
}

/** Bangladesh mobile number as people type it: 01XXXXXXXXX, +8801…, 8801… */
export function isBdMobile(value: string): boolean {
  const digits = value.replace(/[\s-]/g, "");
  return /^(?:\+?88)?01[3-9]\d{8}$/.test(digits);
}
