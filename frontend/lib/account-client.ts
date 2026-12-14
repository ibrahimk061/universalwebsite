import type { Cart } from "@/lib/api/types";
import { announceCart, call, itemCount } from "@/lib/cart-client";

/** Where to go after signing in: only paths on this site (no //evil.example or https:// links). */
export function safeNext(raw: string | null, fallback = "/account/"): string {
  if (raw === null || !raw.startsWith("/") || raw.startsWith("//") || raw.includes("\\") || raw.length > 300) return fallback;
  return raw;
}

/** Password rule mirrored from Laravel (8+ characters with letters and numbers); the server still decides. */
export function passwordProblem(password: string): string | null {
  if (password.length < 8) return "Use at least 8 characters.";
  if (!/[A-Za-z]/.test(password) || !/\d/.test(password)) return "Use both letters and numbers.";
  return null;
}

/** After sign-in the guest cart is merged into the account: refresh the header count. */
export async function refreshCartBadge(): Promise<void> {
  const r = await call<Cart>("/api/cart/");
  if (r.ok) announceCart(itemCount(r.data.items));
}
