"use client";

import { useId, useState } from "react";
import type { Cart } from "@/lib/api/types";
import { call, fieldError } from "@/lib/cart-client";

/**
 * Coupon code field (D-7: one coupon per order). The server checks every
 * rule and sends back the re-priced cart; nothing is calculated here.
 */
export function CouponBox({ cart, onChange }: { cart: Cart; onChange: (cart: Cart) => void }) {
  const id = useId();
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const coupon = cart.coupon;

  const apply = async () => {
    if (busy || code.trim() === "") return;
    setBusy(true);
    setError(null);
    const r = await call<Cart>("/api/cart/coupon/", { method: "POST", body: { code: code.trim() } });
    setBusy(false);
    if (r.ok) {
      setCode("");
      onChange(r.data);
    } else {
      setError(fieldError(r.error, "code") ?? r.error.message);
    }
  };

  const remove = async () => {
    setBusy(true);
    const r = await call<Cart>("/api/cart/coupon/", { method: "DELETE" });
    setBusy(false);
    if (r.ok) onChange(r.data);
    else setError(r.error.message);
  };

  if (coupon) {
    return (
      <div className={`rounded-ctl px-3 py-2 text-sm ${coupon.applied ? "bg-primary-soft" : "bg-surface ring-2 ring-danger"}`} aria-live="polite">
        <div className="flex items-center justify-between gap-3">
          <p>
            <span className="font-bold tracking-wide">{coupon.code}</span>
            {coupon.applied && (
              <span className="text-muted">
                {" "}
                {coupon.discount.amount > 0 && `saves ${coupon.discount.formatted}`}
                {coupon.discount.amount > 0 && coupon.free_shipping && " + "}
                {coupon.free_shipping && "free delivery"}
              </span>
            )}
          </p>
          <button type="button" onClick={remove} disabled={busy} className="min-h-11 font-semibold text-primary underline disabled:opacity-50">
            Remove
          </button>
        </div>
        {coupon.applied && coupon.description && <p className="text-muted">{coupon.description}</p>}
        {!coupon.applied && coupon.message && (
          <p role="alert" className="font-semibold text-danger">
            {coupon.message} Remove the coupon or change your cart to continue.
          </p>
        )}
      </div>
    );
  }

  return (
    <div>
      <label htmlFor={id} className="block text-sm font-semibold">
        Coupon code
      </label>
      <div className="mt-1 flex gap-2">
        <input
          id={id}
          value={code}
          onChange={(e) => setCode(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              void apply();
            }
          }}
          autoComplete="off"
          autoCapitalize="characters"
          spellCheck={false}
          maxLength={40}
          aria-invalid={error !== null}
          aria-describedby={error ? `${id}-error` : undefined}
          className="min-h-11 w-full min-w-0 rounded-ctl border border-line bg-surface px-3 uppercase"
        />
        <button type="button" onClick={apply} disabled={busy || code.trim() === ""} className="btn min-h-11 shrink-0 disabled:opacity-50">
          {busy ? "Checking…" : "Apply"}
        </button>
      </div>
      {error && (
        <p id={`${id}-error`} role="alert" className="mt-1 text-sm font-semibold text-danger">
          {error}
        </p>
      )}
    </div>
  );
}
