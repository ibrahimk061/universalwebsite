"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useId, useState } from "react";
import { AccountWishlist } from "@/components/account/AccountWishlist";
import { FormField, inputClass, secondaryButton } from "@/components/account/FormField";
import { STATUS } from "@/components/order/OrderStatus";
import type { ApiErrorEnvelope, Customer, MyOrder, PageMeta, ReviewableProduct } from "@/lib/api/types";
import { announceCart, call, fieldError } from "@/lib/cart-client";

const dhaka = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Asia/Dhaka" });

/** Account home: profile (name, email), order history, wishlist and sign out. Redirects to sign-in when signed out. */
export function AccountView() {
  const uid = useId();
  const f = (name: string) => `${uid}${name}`;
  const router = useRouter();
  const [me, setMe] = useState<Customer | null>(null);
  const [orders, setOrders] = useState<MyOrder[] | null>(null);
  const [meta, setMeta] = useState<PageMeta | null>(null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [failed, setFailed] = useState<string | null>(null);
  const [reviewable, setReviewable] = useState<ReviewableProduct[]>([]);

  useEffect(() => {
    call<Customer>("/api/me/").then((r) => {
      if (r.ok) setMe(r.data);
      else if (r.status === 401) router.replace("/login/?next=/account/");
      else setFailed(r.error.message);
    });
    fetch("/api/me/orders/", { cache: "no-store" })
      .then((res) => (res.ok ? res.json() : null))
      .then((body: { data: MyOrder[]; meta: PageMeta } | null) => {
        if (body) {
          setOrders(body.data);
          setMeta(body.meta);
        }
      })
      .catch(() => undefined);
    call<ReviewableProduct[]>("/api/me/reviewable/").then((r) => {
      if (r.ok) setReviewable(r.data);
    });
  }, [router]);

  const more = async () => {
    if (meta === null) return;
    setLoadingMore(true);
    const res = await fetch(`/api/me/orders/?page=${meta.current_page + 1}`, { cache: "no-store" }).catch(() => null);
    const body = res?.ok ? ((await res.json()) as { data: MyOrder[]; meta: PageMeta }) : null;
    setLoadingMore(false);
    if (body) {
      setOrders((o) => [...(o ?? []), ...body.data]);
      setMeta(body.meta);
    }
  };

  const signOut = async () => {
    await call<unknown>("/api/auth/logout/", { method: "POST", body: {} });
    announceCart(0);
    router.replace("/");
    router.refresh();
  };

  if (failed) {
    return (
      <p role="alert" className="rounded-crd bg-surface p-8 text-center ring-1 ring-line">
        {failed}
      </p>
    );
  }
  if (me === null) return <div className="h-64 animate-pulse rounded-crd bg-primary-soft" aria-label="Loading your account" />;

  return (
    <div className="grid gap-8 lg:grid-cols-3">
      <div className="space-y-10 lg:col-span-2">
        <section aria-labelledby={f("orders-title")} className="space-y-4">
          <h2 id={f("orders-title")} className="font-display text-2xl font-extrabold">
            Your orders
          </h2>
          {orders === null ? (
            <div className="h-40 animate-pulse rounded-crd bg-primary-soft" aria-label="Loading orders" />
          ) : orders.length === 0 ? (
            <p className="rounded-crd bg-surface p-6 ring-1 ring-line">
              No orders yet.{" "}
              <Link href="/" className="font-semibold text-primary underline">
                Start shopping
              </Link>
              . Orders you place while signed in appear here.
            </p>
          ) : (
            <>
              <ul className="divide-y divide-line overflow-hidden rounded-crd bg-surface ring-1 ring-line">
                {orders.map((o) => (
                  <li key={o.reference}>
                    <Link href={`/order/${o.reference}/`} className="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-primary-soft">
                      <span>
                        <span className="block font-semibold">{o.reference}</span>
                        <span className="text-sm text-muted">
                          {dhaka.format(new Date(o.placed_at))} · {o.item_count} {o.item_count === 1 ? "item" : "items"}
                        </span>
                      </span>
                      <span className="text-right">
                        <span className="block font-semibold">{o.total.formatted}</span>
                        <span className="text-sm text-muted">{STATUS[o.status] ?? o.status}</span>
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
              {meta !== null && meta.current_page < meta.last_page && (
                <button type="button" onClick={() => void more()} disabled={loadingMore} className={`${secondaryButton} w-full disabled:opacity-50`}>
                  {loadingMore ? "Loading…" : "Show older orders"}
                </button>
              )}
            </>
          )}
        </section>
        <AccountWishlist />
      </div>

      <aside className="space-y-6">
        {reviewable.length > 0 && (
          <section aria-labelledby={f("review-title")} className="space-y-3 rounded-crd bg-surface p-5 ring-1 ring-line">
            <h2 id={f("review-title")} className="font-display text-xl font-extrabold">
              Review your purchases
            </h2>
            <p className="text-sm text-muted">Your orders with these products have arrived. Tell other parents what you think.</p>
            <ul className="space-y-2">
              {reviewable.map((p) => (
                <li key={p.id} className="flex items-center justify-between gap-3">
                  <span className="font-semibold">{p.name}</span>
                  <Link href={`${p.url}#write-review`} className="shrink-0 text-sm font-semibold text-primary underline">
                    Write a review<span className="sr-only"> of {p.name}</span>
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        )}
        <Profile me={me} onSaved={setMe} />
        <button type="button" onClick={() => void signOut()} className={`${secondaryButton} w-full`}>
          Sign out
        </button>
      </aside>
    </div>
  );
}

function Profile({ me, onSaved }: { me: Customer; onSaved: (c: Customer) => void }) {
  const uid = useId();
  const f = (name: string) => `${uid}${name}`;
  const [name, setName] = useState(me.name);
  const [email, setEmail] = useState(me.email ?? "");
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);

  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setSaved(false);
    const r = await call<Customer>("/api/me/", { method: "PATCH", body: { name: name.trim(), email: email.trim() } });
    setBusy(false);
    if (r.ok) {
      setError(null);
      setSaved(true);
      onSaved(r.data);
    } else setError(r.error);
  };

  return (
    <form onSubmit={save} noValidate className="space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line" aria-labelledby={f("profile-title")}>
      <h2 id="profile-title" className="font-display text-xl font-extrabold">
        Your details
      </h2>
      <FormField id={f("name")} label="Name" error={fieldError(error, "name")}>
        <input id={f("name")} autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} aria-describedby={`${f("name-error")}`} className={inputClass} />
      </FormField>
      <div className="space-y-1">
        <p className="font-semibold">Mobile number</p>
        <p>{me.phone.replace(/^\+88/, "")}</p>
        <p className="text-sm text-muted">To change your number, please contact us.</p>
      </div>
      <FormField id={f("email")} label="Email (optional)" error={fieldError(error, "email")}>
        <input id={f("email")} type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} aria-describedby={`${f("email-error")}`} className={inputClass} />
      </FormField>
      {error && !fieldError(error, "name") && !fieldError(error, "email") && (
        <p role="alert" className="text-sm font-semibold text-danger">
          {error.message}
        </p>
      )}
      <p role="status" className="text-sm text-muted">
        {saved ? "Saved." : ""}
      </p>
      <button type="submit" disabled={busy} className="btn w-full disabled:opacity-50">
        {busy ? "Saving…" : "Save"}
      </button>
    </form>
  );
}
