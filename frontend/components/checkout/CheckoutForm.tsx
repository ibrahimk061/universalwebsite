"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { CouponBox } from "@/components/cart/CouponBox";
import { Summary } from "@/components/cart/Summary";
import { safeGatewayUrl } from "@/lib/payments";
import type { ApiErrorEnvelope, Cart, Customer, OnlineGateway, OrderView, ShippingArea, Totals } from "@/lib/api/types";
import { announceCart, call, fieldError, isBdMobile } from "@/lib/cart-client";
import { track } from "@/lib/tracking/client";
import { cartParams } from "@/lib/tracking/events";

type Form = {
  name: string;
  phone: string;
  email: string;
  district: string;
  police_station: string;
  address_line: string;
  landmark: string;
  note: string;
};
const EMPTY: Form = { name: "", phone: "", email: "", district: "", police_station: "", address_line: "", landmark: "", note: "" };

/** What the shopper picked: cash on delivery, or a gateway with "advance" (delivery charge now) or "full". */
type PayChoice = { method: "cod" } | { method: OnlineGateway; plan: "advance" | "full" };

/**
 * Guest checkout (D-4, D-5, D-12): cash on delivery, or bKash/Nagad for the
 * delivery charge or the full amount (owner, 2027-01-02). Delivery options
 * and every total come from the server for the chosen address; the order
 * is placed with the total the shopper saw, and Laravel refuses it if that
 * changed. A retried click reuses the same Idempotency-Key, so one order.
 * Online orders then go to the gateway; Laravel records the payment only
 * after the gateway's API confirms it.
 */
export function CheckoutForm({ areas, gateways }: { areas: ShippingArea[]; gateways: { key: OnlineGateway; label: string }[] }) {
  const router = useRouter();
  const [cart, setCart] = useState<Cart | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [form, setForm] = useState<Form>(EMPTY);
  const [methodId, setMethodId] = useState<number | null>(null);
  const [quoting, setQuoting] = useState(false);
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);
  const [local, setLocal] = useState<Partial<Record<keyof Form | "method", string>>>({});
  const [placing, setPlacing] = useState(false);
  const [pay, setPay] = useState<PayChoice>({ method: "cod" });
  const attempt = useRef<{ key: string; payload: string } | null>(null);

  const [signedInAs, setSignedInAs] = useState<string | null>(null);

  useEffect(() => {
    call<Cart>("/api/cart/").then((r) => {
      if (!r.ok) return setLoadError(r.error.message);
      setCart(r.data);
      if (r.data.items.length > 0) track("begin_checkout", cartParams(r.data.totals.total.currency, r.data.items, r.data.totals.total));
    });
    // Signed-in customers: fill empty fields from the account (they can still change them for this order).
    call<Customer>("/api/me/").then((r) => {
      if (!r.ok) return;
      setSignedInAs(r.data.name);
      setForm((f) => ({
        ...f,
        name: f.name || r.data.name,
        phone: f.phone || r.data.phone.replace(/^\+88/, ""),
        email: f.email || (r.data.email ?? ""),
      }));
    });
  }, []);

  const freeDelivery = cart?.totals.shipping?.amount === 0;
  const effectivePlan = pay.method === "cod" ? null : freeDelivery ? "full" : pay.plan;

  const stations = areas.find((a) => a.district === form.district)?.police_stations ?? [];
  const options = cart?.shipping_options ?? [];

  const quote = async (district: string, station: string, preferred: number | null) => {
    if (!district) return;
    setQuoting(true);
    const first = await call<Cart>("/api/cart/quote/", { method: "POST", body: { district, police_station: station || null } });
    if (!first.ok) {
      setQuoting(false);
      setError(first.error);
      return;
    }
    const available = first.data.shipping_options ?? [];
    const choice = available.find((o) => o.id === preferred) ?? available[0] ?? null;
    setMethodId(choice?.id ?? null);
    if (choice === null) {
      setCart(first.data);
      setQuoting(false);
      return;
    }
    const second = await call<Cart>("/api/cart/quote/", {
      method: "POST",
      body: { district, police_station: station || null, shipping_method_id: choice.id },
    });
    setQuoting(false);
    if (second.ok) setCart(second.data);
    else setError(second.error);
  };

  const update = (field: keyof Form, value: string) => {
    setForm((f) => ({ ...f, [field]: value, ...(field === "district" ? { police_station: "" } : {}) }));
    setLocal((l) => ({ ...l, [field]: undefined }));
    if (field === "district") void quote(value, "", methodId);
    if (field === "police_station") void quote(form.district, value, methodId);
  };

  const chooseMethod = (id: number) => {
    setMethodId(id);
    void quote(form.district, form.police_station, id);
  };

  const validate = (): boolean => {
    const problems: typeof local = {};
    if (form.name.trim().length < 2) problems.name = "Enter your name.";
    if (!isBdMobile(form.phone)) problems.phone = "Enter a Bangladesh mobile number, e.g. 01712345678.";
    if (form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) problems.email = "Enter a valid email or leave it empty.";
    if (!form.district) problems.district = "Choose your district.";
    if (!form.police_station) problems.police_station = "Choose your police station / thana.";
    if (form.address_line.trim().length < 5) problems.address_line = "Enter your house, road and area.";
    if (methodId === null) problems.method = "Choose a delivery option.";
    setLocal(problems);
    return Object.keys(problems).length === 0;
  };

  const place = async () => {
    if (!cart || placing || !validate() || cart.totals.shipping === null) return;
    const payload = {
      customer: { name: form.name.trim(), phone: form.phone.trim(), email: form.email.trim() || null },
      address: {
        district: form.district,
        police_station: form.police_station,
        address_line: form.address_line.trim(),
        landmark: form.landmark.trim() || null,
      },
      shipping_method_id: methodId,
      payment_method: pay.method,
      payment_plan: pay.method === "cod" ? null : effectivePlan,
      customer_note: form.note.trim() || null,
      expected_total: cart.totals.total.amount,
    };
    const serialised = JSON.stringify(payload);
    // Same payload after a lost connection: same key, so the server returns the order it may already have made.
    if (attempt.current?.payload !== serialised) attempt.current = { key: crypto.randomUUID(), payload: serialised };

    setPlacing(true);
    setError(null);
    // Shipping tier = the chosen delivery option.
    const tier = cart.shipping_options?.find((o) => o.id === methodId)?.title;
    const params = { ...cartParams(cart.totals.total.currency, cart.items, cart.totals.total), ...(cart.coupon?.applied ? { coupon: cart.coupon.code } : {}) };
    track("add_shipping_info", { ...params, ...(tier ? { shipping_tier: tier } : {}) });
    track("add_payment_info", { ...params, payment_type: pay.method });
    const r = await call<OrderView>("/api/orders/", { method: "POST", body: payload, headers: { "Idempotency-Key": attempt.current.key } });
    if (r.ok) {
      announceCart(0);
      const orderPage = `/order/${r.data.reference}/?t=${encodeURIComponent(r.data.access_token ?? "")}&placed=1`;
      const gateway = safeGatewayUrl(r.data.payment_redirect?.url);
      if (gateway) {
        window.location.assign(gateway);
        return;
      }
      router.push(r.data.payment_redirect ? `${orderPage}&payment=error` : orderPage);
      return;
    }
    setPlacing(false);
    if (r.status !== 0) attempt.current = null; // the server answered: a new click is a new attempt
    if (r.error.code === "price_changed") {
      const totals = r.error.details?.totals as Totals | undefined;
      if (totals) setCart((c) => (c ? { ...c, totals } : c));
    }
    setError(r.error);
  };

  if (cart === null) {
    return loadError ? (
      <p role="alert" className="rounded-crd bg-surface p-8 text-center ring-1 ring-line">
        {loadError}
      </p>
    ) : (
      <div className="h-96 animate-pulse rounded-crd bg-primary-soft" aria-label="Loading checkout" />
    );
  }
  if (cart.items.length === 0) {
    return (
      <div className="rounded-crd bg-surface p-12 text-center ring-1 ring-line">
        <p className="font-display text-xl font-bold">Your cart is empty</p>
        <Link href="/" className="btn mt-6">
          Continue shopping
        </Link>
      </div>
    );
  }

  const err = (field: keyof Form | "method", apiField: string) => local[field] ?? fieldError(error, apiField);
  const input = "h-12 w-full rounded-ctl border border-line bg-surface px-3 aria-[invalid=true]:border-danger";

  return (
    <form
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        void place();
      }}
      className="grid gap-8 lg:grid-cols-3"
    >
      <div className="space-y-8 lg:col-span-2">
        <fieldset className="space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line">
          <legend className="px-1 font-display text-lg font-extrabold">Your details</legend>
          <p className="text-sm text-muted">
            {signedInAs !== null ? (
              <>Signed in as {signedInAs}. This order will appear in your account.</>
            ) : (
              <>
                Have an account?{" "}
                <Link href="/login/?next=/checkout/" className="font-semibold text-primary underline">
                  Sign in
                </Link>{" "}
                to see this order later in your account. Or just continue as a guest.
              </>
            )}
          </p>
          <Field id="name" label="Full name" error={err("name", "customer.name")}>
            <input id="name" autoComplete="name" value={form.name} onChange={(e) => update("name", e.target.value)} aria-invalid={!!err("name", "customer.name")} aria-describedby="name-error" className={input} />
          </Field>
          <Field id="phone" label="Mobile number" hint="We call this number to confirm your order." error={err("phone", "customer.phone")}>
            <input id="phone" type="tel" inputMode="tel" autoComplete="tel" placeholder="01XXXXXXXXX" value={form.phone} onChange={(e) => update("phone", e.target.value)} aria-invalid={!!err("phone", "customer.phone")} aria-describedby="phone-hint phone-error" className={input} />
          </Field>
          <Field id="email" label="Email (optional)" error={err("email", "customer.email")}>
            <input id="email" type="email" autoComplete="email" value={form.email} onChange={(e) => update("email", e.target.value)} aria-invalid={!!err("email", "customer.email")} aria-describedby="email-error" className={input} />
          </Field>
        </fieldset>

        <fieldset className="space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line">
          <legend className="px-1 font-display text-lg font-extrabold">Delivery address</legend>
          {areas.length === 0 && <p role="alert" className="text-sm text-danger">Delivery areas could not be loaded. Please refresh the page.</p>}
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="district" label="District" error={err("district", "address.district")}>
              <select id="district" autoComplete="address-level1" value={form.district} onChange={(e) => update("district", e.target.value)} aria-invalid={!!err("district", "address.district")} aria-describedby="district-error" className={input}>
                <option value="">Choose district</option>
                {areas.map((a) => (
                  <option key={a.district} value={a.district} disabled={!a.served}>
                    {a.district}
                    {a.served ? "" : " (no delivery yet)"}
                  </option>
                ))}
              </select>
            </Field>
            <Field id="police_station" label="Police station / Thana" error={err("police_station", "address.police_station")}>
              <select id="police_station" autoComplete="address-level2" value={form.police_station} disabled={!form.district} onChange={(e) => update("police_station", e.target.value)} aria-invalid={!!err("police_station", "address.police_station")} aria-describedby="police_station-error" className={`${input} disabled:opacity-50`}>
                <option value="">Choose police station</option>
                {stations.map((s) => (
                  <option key={s} value={s}>
                    {s}
                  </option>
                ))}
              </select>
            </Field>
          </div>
          <Field id="address_line" label="House, road, area" error={err("address_line", "address.address_line")}>
            <input id="address_line" autoComplete="street-address" value={form.address_line} onChange={(e) => update("address_line", e.target.value)} aria-invalid={!!err("address_line", "address.address_line")} aria-describedby="address_line-error" className={input} />
          </Field>
          <Field id="landmark" label="Landmark (optional)" error={err("landmark", "address.landmark")}>
            <input id="landmark" value={form.landmark} onChange={(e) => update("landmark", e.target.value)} aria-describedby="landmark-error" className={input} />
          </Field>
        </fieldset>

        <fieldset className="space-y-3 rounded-crd bg-surface p-5 ring-1 ring-line" aria-describedby="method-error">
          <legend className="px-1 font-display text-lg font-extrabold">Delivery option</legend>
          {!form.district ? (
            <p className="text-sm text-muted">Choose your district to see delivery options and charges.</p>
          ) : quoting && options.length === 0 ? (
            <p className="text-sm text-muted">Checking delivery options…</p>
          ) : options.length === 0 ? (
            <p className="text-sm font-semibold text-danger">Sorry, we don’t deliver to this area yet.</p>
          ) : (
            options.map((o) => (
              <label key={o.id} className={`flex cursor-pointer items-center justify-between gap-3 rounded-ctl border-2 px-4 py-3 ${methodId === o.id ? "border-primary bg-primary-soft" : "border-line"}`}>
                <span className="flex items-center gap-3">
                  <input type="radio" name="shipping" checked={methodId === o.id} onChange={() => chooseMethod(o.id)} className="size-4 accent-[var(--c-primary)]" />
                  {o.title}
                </span>
                <span className="font-semibold">{o.cost.amount === 0 ? "Free" : o.cost.formatted}</span>
              </label>
            ))
          )}
          <ErrorText id="method-error" text={err("method", "shipping_method_id")} />
        </fieldset>

        <fieldset className="space-y-3 rounded-crd bg-surface p-5 ring-1 ring-line">
          <legend className="px-1 font-display text-lg font-extrabold">Payment</legend>
          <PaymentChoice gateways={gateways} value={pay} onChange={setPay} deliveryCharge={cart.totals.shipping} total={cart.totals.total.formatted} />
          <Field id="note" label="Note for us (optional)" error={fieldError(error, "customer_note")}>
            <textarea id="note" rows={3} maxLength={500} value={form.note} onChange={(e) => update("note", e.target.value)} className="w-full rounded-ctl border border-line bg-surface p-3" />
          </Field>
        </fieldset>
      </div>

      <aside className="h-fit space-y-5 rounded-crd bg-surface p-5 ring-1 ring-line lg:sticky lg:top-4">
        <h2 className="font-display text-xl font-extrabold">Your order</h2>
        <ul className="space-y-2 text-sm">
          {cart.items.map((item) => (
            <li key={item.id} className="flex justify-between gap-3">
              <span>
                {item.quantity} × {item.product_name}
                {item.variant_label && <span className="text-muted"> ({item.variant_label})</span>}
              </span>
              <span className="shrink-0">{item.line_total.formatted}</span>
            </li>
          ))}
        </ul>
        <CouponBox
          cart={cart}
          onChange={(next) => {
            setCart(next);
            // The coupon reply has no address; price delivery again for the chosen one.
            if (form.district) void quote(form.district, form.police_station, methodId);
          }}
        />
        <div aria-live="polite" aria-busy={quoting}>
          <Summary totals={cart.totals} shippingLabel={form.district ? "Choose an option" : "Choose your address"} />
        </div>
        {error && !error.fields && <CheckoutError error={error} />}
        {!cart.valid_for_checkout && (
          <p className="text-sm font-semibold text-danger">
            Some items need attention. <Link href="/cart/" className="underline">Review your cart</Link>
          </p>
        )}
        <button type="submit" disabled={placing || quoting || !cart.valid_for_checkout || cart.coupon?.applied === false} className="btn w-full disabled:cursor-not-allowed disabled:opacity-50">
          {placing ? "Placing your order…" : pay.method === "cod" ? `Place order (${cart.totals.total.formatted})` : `Place order and pay with ${gatewayLabel(gateways, pay.method)}`}
        </button>
        <p className="text-xs text-muted">
          {pay.method === "cod"
            ? "We will call you to confirm your order before it is sent. You pay the delivery person."
            : effectivePlan === "advance"
              ? "You pay the delivery charge now and the rest to the delivery person. We will call you to confirm your order."
              : "You pay the full amount now. We will call you to confirm your order."}
        </p>
      </aside>
    </form>
  );
}

function gatewayLabel(gateways: { key: OnlineGateway; label: string }[], key: OnlineGateway): string {
  return gateways.find((g) => g.key === key)?.label ?? key;
}

/** Cash on delivery, or a gateway with "delivery charge now" / "full amount now". */
function PaymentChoice({
  gateways,
  value,
  onChange,
  deliveryCharge,
  total,
}: {
  gateways: { key: OnlineGateway; label: string }[];
  value: PayChoice;
  onChange: (next: PayChoice) => void;
  deliveryCharge: Totals["shipping"];
  total: string;
}) {
  const advance = deliveryCharge !== null && deliveryCharge.amount > 0;
  const box = (on: boolean) => `flex cursor-pointer items-center gap-3 rounded-ctl border-2 px-4 py-3 ${on ? "border-primary bg-primary-soft" : "border-line"}`;
  return (
    <div className="space-y-3">
      <label className={box(value.method === "cod")}>
        <input type="radio" name="payment" checked={value.method === "cod"} onChange={() => onChange({ method: "cod" })} className="size-4 accent-[var(--c-primary)]" />
        Cash on delivery
      </label>
      {gateways.map((g) => (
        <label key={g.key} className={box(value.method === g.key)}>
          <input
            type="radio"
            name="payment"
            checked={value.method === g.key}
            onChange={() => onChange({ method: g.key, plan: advance ? "advance" : "full" })}
            className="size-4 accent-[var(--c-primary)]"
          />
          Pay with {g.label}
        </label>
      ))}
      {value.method !== "cod" && (
        <fieldset className="space-y-2 rounded-ctl bg-background p-3">
          <legend className="sr-only">How much to pay now</legend>
          {advance && (
            <label className="flex cursor-pointer items-start gap-3">
              <input type="radio" name="plan" checked={value.plan === "advance"} onChange={() => onChange({ method: value.method, plan: "advance" })} className="mt-1 size-4 accent-[var(--c-primary)]" />
              <span>
                <span className="font-semibold">Delivery charge now ({deliveryCharge.formatted})</span>
                <span className="block text-sm text-muted">Pay the rest in cash on delivery.</span>
              </span>
            </label>
          )}
          <label className="flex cursor-pointer items-start gap-3">
            <input type="radio" name="plan" checked={value.plan === "full" || !advance} onChange={() => onChange({ method: value.method, plan: "full" })} className="mt-1 size-4 accent-[var(--c-primary)]" />
            <span>
              <span className="font-semibold">Full amount now ({total})</span>
              <span className="block text-sm text-muted">Nothing to pay on delivery.</span>
            </span>
          </label>
        </fieldset>
      )}
    </div>
  );
}

function Field({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error: string | null | undefined; children: React.ReactNode }) {
  return (
    <div className="space-y-1">
      <label htmlFor={id} className="block font-semibold">
        {label}
      </label>
      {hint && (
        <p id={`${id}-hint`} className="text-sm text-muted">
          {hint}
        </p>
      )}
      {children}
      <ErrorText id={`${id}-error`} text={error} />
    </div>
  );
}

function ErrorText({ id, text }: { id: string; text: string | null | undefined }) {
  return (
    <p id={id} className="text-sm font-semibold text-danger" role={text ? "alert" : undefined}>
      {text ?? ""}
    </p>
  );
}

function CheckoutError({ error }: { error: ApiErrorEnvelope["error"] }) {
  const text: Record<string, string> = {
    price_changed: "Prices or delivery changed since you opened checkout. Please check the new total and place the order again.",
    too_many_open_orders: "This phone number already has the maximum number of open orders. Please wait until they are delivered, or call us.",
    phone_blocked: "We can’t take orders for this phone number online. Please call us.",
    item_unavailable: "Some items are no longer available.",
    cart_empty: "Your cart is empty.",
    advance_unavailable: "Delivery is free for this order, so choose “Full amount now” or cash on delivery.",
  };
  return (
    <div role="alert" className="rounded-ctl bg-danger/10 p-3 text-sm font-semibold text-danger">
      {text[error.code] ?? error.message}
      {error.code === "item_unavailable" && (
        <>
          {" "}
          <Link href="/cart/" className="underline">
            Review your cart
          </Link>
        </>
      )}
    </div>
  );
}
