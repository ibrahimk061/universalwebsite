"use client";

import { useSyncExternalStore } from "react";
import { call } from "@/lib/cart-client";

/**
 * Saved-product ids for the signed-in customer, shared by every heart button
 * on the page. Loaded once per page view; guests get a 401 from the
 * storefront route without a call to the API, and stay "signed out".
 */
type State = { status: "idle" | "loading" | "ready" | "signed_out"; ids: ReadonlySet<number> };

let state: State = { status: "idle", ids: new Set() };
const listeners = new Set<() => void>();
const SERVER_STATE: State = { status: "idle", ids: new Set() };

function set(next: State): void {
  state = next;
  listeners.forEach((l) => l());
}

function load(): void {
  if (state.status !== "idle") return;
  set({ ...state, status: "loading" });
  void call<number[]>("/api/me/wishlist/ids/").then((r) => {
    if (r.ok) set({ status: "ready", ids: new Set(r.data) });
    else set({ status: r.status === 401 ? "signed_out" : "idle", ids: new Set() });
  });
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  load();
  return () => listeners.delete(listener);
}

export function useWishlist(): State {
  return useSyncExternalStore(subscribe, () => state, () => SERVER_STATE);
}

export type ToggleResult = { ok: true; saved: boolean } | { ok: false; signedOut: boolean; message: string };

/** Save or un-save. The heart flips at once and goes back if the server says no. */
export async function toggleWishlist(productId: number): Promise<ToggleResult> {
  if (state.status === "signed_out") return { ok: false, signedOut: true, message: "Sign in to save products." };
  const saved = state.ids.has(productId);
  const optimistic = new Set(state.ids);
  if (saved) optimistic.delete(productId);
  else optimistic.add(productId);
  const before = state;
  set({ status: "ready", ids: optimistic });

  const r = saved
    ? await call<number[]>(`/api/me/wishlist/${productId}/`, { method: "DELETE" })
    : await call<number[]>("/api/me/wishlist/", { method: "POST", body: { product_id: productId } });
  if (r.ok) {
    set({ status: "ready", ids: new Set(r.data) });
    return { ok: true, saved: !saved };
  }
  if (r.status === 401) {
    set({ status: "signed_out", ids: new Set() });
    return { ok: false, signedOut: true, message: "Sign in to save products." };
  }
  set(before);
  return { ok: false, signedOut: false, message: r.error.fields?.product_id?.[0] ?? r.error.message };
}

/** Lets the account page drop a removed item without reloading the ids. */
export function forgetWishlistItem(productId: number, ids: number[]): void {
  void productId;
  set({ status: "ready", ids: new Set(ids) });
}
