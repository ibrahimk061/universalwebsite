"use client";

import Link from "next/link";
import { useParams, useSearchParams } from "next/navigation";
import { useEffect, useRef, useState, useSyncExternalStore } from "react";
import type { OrderView } from "@/lib/api/types";
import { call } from "@/lib/cart-client";
import { consentServerSnapshot, consentSnapshot, subscribeConsent, track } from "@/lib/tracking/client";
import { purchaseParams } from "@/lib/tracking/events";
import { OrderPayment } from "./OrderPayment";
import { OrderReturns } from "./OrderReturns";

export const STATUS: Record<string, string> = {
  pending: "Received, waiting for our call",
  confirmed: "Confirmed",
  on_hold: "On hold",
  processing: "Being packed",
  shipped: "Sent with the courier",
  delivered: "Delivered",
  cancelled: "Cancelled",
  returned: "Returned",
};

const dhaka = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Dhaka" });

/**
 * Order confirmation and tracking (link with the order's access token).
 * Shows no street address: these links get forwarded (API_CONTRACT §5).
 */
export function OrderStatus() {
  const { reference } = useParams<{ reference: string }>();
  const search = useSearchParams();
  const token = search.get("t") ?? "";
  const justPlaced = search.get("placed") === "1";
  const paymentResult = search.get("payment");
  const [order, setOrder] = useState<OrderView | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [cancelling, setCancelling] = useState(false);
  const base = `/api/orders/${encodeURIComponent(reference)}/`;
  // Signed-in customers open their orders from the account page without the link token.
  const query = token === "" ? "" : `?t=${encodeURIComponent(token)}`;

  useEffect(() => {
    call<OrderView>(`${base}${query}`).then((r) =>
      r.ok ? setOrder(r.data) : setError(r.status === 404 ? "We couldn’t find this order. Please check the link." : r.error.message),
    );
  }, [base, query]);

  // purchase: once per order (the server remembers), only after the shopper accepted tracking (D-17/D-18).
  const consent = useSyncExternalStore(subscribeConsent, consentSnapshot, consentServerSnapshot);
  const sent = useRef(false);
  useEffect(() => {
    if (!order?.tracking || order.tracking.purchase_sent || order.status === "cancelled" || consent !== "granted" || sent.current) return;
    sent.current = true;
    track("purchase", purchaseParams(order));
    void call(`${base}purchase-sent/${query}`, { method: "POST", body: {} });
  }, [order, consent, base, query]);

  const cancel = async () => {
    if (!window.confirm("Cancel this order?")) return;
    setCancelling(true);
    const r = await call<OrderView>(`${base}cancel/${query}`, { method: "POST", body: {} });
    setCancelling(false);
    if (r.ok) setOrder(r.data);
    else setError(r.error.message);
  };

  if (order === null) {
    return error ? (
      <p role="alert" className="rounded-crd bg-surface p-8 text-center ring-1 ring-line">
        {error}
      </p>
    ) : (
      <div className="h-96 animate-pulse rounded-crd bg-primary-soft" aria-label="Loading your order" />
    );
  }

  return (
    <div className="space-y-6">
      {justPlaced && order.status === "pending" && (
        <div role="status" className="rounded-crd bg-primary-soft p-6">
          <p className="font-display text-2xl font-extrabold text-primary">Thank you, {order.customer.name}!</p>
          <p className="mt-2">
            We’ve received your order <strong>{order.reference}</strong>. We will call {order.customer.phone} to confirm it before sending.
            Keep this page’s link to check your order later.
          </p>
        </div>
      )}
      <div className="grid gap-6 lg:grid-cols-3">
        <section className="space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line lg:col-span-2" aria-labelledby="items">
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="items" className="font-display text-xl font-extrabold">
              Order {order.reference}
            </h2>
            <p className="text-sm text-muted">Placed {dhaka.format(new Date(order.placed_at))}</p>
          </div>
          <p>
            Status: <strong>{STATUS[order.status] ?? order.status}</strong>
          </p>
          <ul className="divide-y divide-line">
            {order.items.map((item, i) => (
              <li key={i} className="flex justify-between gap-3 py-3 text-sm">
                <span>
                  {item.quantity} × {item.product_name}
                  {item.variant_label && <span className="text-muted"> ({item.variant_label})</span>}
                </span>
                <span className="shrink-0 font-semibold">{item.line_total.formatted}</span>
              </li>
            ))}
          </ul>
          {order.timeline.length > 0 && (
            <div>
              <h3 className="mb-2 font-bold">History</h3>
              <ol className="space-y-1 text-sm text-muted">
                {order.timeline.map((t, i) => (
                  <li key={i}>
                    {STATUS[t.status] ?? t.status}
                    {t.at && ` · ${dhaka.format(new Date(t.at))}`}
                  </li>
                ))}
              </ol>
            </div>
          )}
        </section>
        <aside className="h-fit space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line">
          <dl className="space-y-2 text-sm">
            <div className="flex justify-between">
              <dt>Subtotal</dt>
              <dd>{order.totals.subtotal.formatted}</dd>
            </div>
            {order.totals.discount.amount > 0 && (
              <div className="flex justify-between text-success">
                <dt>Discount{order.coupon ? ` (${order.coupon})` : ""}</dt>
                <dd>−{order.totals.discount.formatted}</dd>
              </div>
            )}
            <div className="flex justify-between">
              <dt>VAT</dt>
              <dd>{order.totals.vat.formatted}</dd>
            </div>
            <div className="flex justify-between">
              <dt>Delivery{order.shipping.title ? ` (${order.shipping.title})` : ""}</dt>
              <dd>{order.totals.shipping.formatted}</dd>
            </div>
            <div className="flex justify-between border-t border-line pt-2 text-base font-bold">
              <dt>{order.payment_method === "cod" ? "Total (cash on delivery)" : "Total"}</dt>
              <dd className="text-primary">{order.totals.total.formatted}</dd>
            </div>
          </dl>
          <OrderPayment order={order} endpoint={`${base}payments/${query}`} result={paymentResult} />
          {order.address && (
            <p className="text-sm text-muted">
              Delivering to {order.address.police_station}, {order.address.district}
            </p>
          )}
          {order.can_cancel && (
            <button type="button" onClick={cancel} disabled={cancelling} className="w-full rounded-ctl border-2 border-danger px-4 py-2 font-semibold text-danger hover:bg-danger/10 disabled:opacity-50">
              {cancelling ? "Cancelling…" : "Cancel order"}
            </button>
          )}
          {error && (
            <p role="alert" className="text-sm font-semibold text-danger">
              {error}
            </p>
          )}
          <Link href="/" className="block text-center text-sm font-semibold text-primary hover:underline">
            Continue shopping
          </Link>
        </aside>
      </div>
      <OrderReturns order={order} endpoint={`${base}returns/${query}`} onChange={setOrder} />
    </div>
  );
}
