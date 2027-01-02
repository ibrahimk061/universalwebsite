"use client";

import { useState } from "react";
import type { OrderView } from "@/lib/api/types";
import { call } from "@/lib/cart-client";
import { safeGatewayUrl } from "@/lib/payments";

const GATEWAY: Record<string, string> = { bkash: "bKash", nagad: "Nagad" };

const RESULT: Record<string, { tone: "ok" | "bad" | "wait"; text: string }> = {
  success: { tone: "ok", text: "Payment received. Thank you!" },
  pending: { tone: "wait", text: "We’re still waiting for the payment to be confirmed. This page will show it once it is." },
  cancelled: { tone: "bad", text: "The payment was cancelled. You can try again below, or pay cash on delivery when we call you." },
  failed: { tone: "bad", text: "The payment didn’t go through. You can try again below." },
  error: { tone: "bad", text: "We couldn’t open the payment page. Your order is placed: you can try paying again below." },
};

/**
 * Online payment state on the order page: what was paid, what is left for
 * the delivery person, and a button to (re)start bKash/Nagad. The amounts
 * come from the server, which records a payment only after the gateway
 * confirms it; `result` (from the return URL) is just a message.
 */
export function OrderPayment({ order, endpoint, result }: { order: OrderView; endpoint: string; result: string | null }) {
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const p = order.payment;
  if (!p || order.payment_method === "cod") return null;
  // A paid order ignores a stale "failed" message from an earlier attempt.
  const message = result && RESULT[result] && !(result !== "success" && p.paid.amount > 0 && !p.can_pay) ? RESULT[result] : null;

  const start = async () => {
    setStarting(true);
    setError(null);
    const r = await call<{ redirect_url: string }>(endpoint, { method: "POST", body: {} });
    const url = r.ok ? safeGatewayUrl(r.data.redirect_url) : null;
    if (url) {
      window.location.assign(url);
      return;
    }
    setStarting(false);
    setError(r.ok ? "Please try again." : r.error.message);
  };

  const gateway = GATEWAY[order.payment_method] ?? order.payment_method;
  return (
    <div className="space-y-3 border-t border-line pt-4 text-sm">
      {message && (
        <p role="status" className={`rounded-ctl p-3 font-semibold ${message.tone === "ok" ? "bg-success/10 text-success" : message.tone === "bad" ? "bg-danger/10 text-danger" : "bg-primary-soft"}`}>
          {message.text}
        </p>
      )}
      <dl className="space-y-1">
        <div className="flex justify-between">
          <dt>Paid with {gateway}</dt>
          <dd className="font-semibold">{p.paid.formatted}</dd>
        </div>
        <div className="flex justify-between">
          <dt>To pay on delivery</dt>
          <dd className="font-semibold">{p.due.formatted}</dd>
        </div>
      </dl>
      {p.payments
        .filter((x) => x.status === "paid" && x.trx_id)
        .map((x) => (
          <p key={x.trx_id} className="text-muted">
            {GATEWAY[x.gateway] ?? x.gateway} transaction {x.trx_id}
          </p>
        ))}
      {p.can_pay && (
        <button type="button" onClick={start} disabled={starting} className="btn w-full disabled:opacity-50">
          {starting ? "Opening " + gateway + "…" : `Pay ${p.pay_amount.formatted} with ${gateway}`}
        </button>
      )}
      {error && (
        <p role="alert" className="font-semibold text-danger">
          {error}
        </p>
      )}
    </div>
  );
}
