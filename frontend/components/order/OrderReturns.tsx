"use client";

import { useId, useState } from "react";
import type { ApiErrorEnvelope, OrderView } from "@/lib/api/types";
import { call, fieldError } from "@/lib/cart-client";
import { downscalePhoto } from "@/lib/image-resize";

const MAX_PHOTOS = 3;
const day = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Asia/Dhaka" });
const BADGE: Record<string, string> = {
  requested: "bg-primary-soft text-primary",
  approved: "bg-success/10 text-success",
  rejected: "bg-danger/10 text-danger",
  refunded: "bg-success/10 text-success",
};

/** Return requests on the order page (D-9): 7 days after delivery, reason + photos, staff decide. */
export function OrderReturns({ order, endpoint, onChange }: { order: OrderView; endpoint: string; onChange: (order: OrderView) => void }) {
  const returns = order.returns;
  const id = useId();
  const [open, setOpen] = useState(false);
  const [quantities, setQuantities] = useState<Record<string, number>>({});
  const [reason, setReason] = useState("");
  const [details, setDetails] = useState("");
  const [photos, setPhotos] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);
  const [done, setDone] = useState(false);

  if (!returns || (!returns.can_request && returns.requests.length === 0)) return null;
  const items = order.items.filter((item) => item.id !== undefined && (returns.returnable[String(item.id)] ?? 0) > 0);

  const pickPhotos = async (files: FileList | null) => {
    if (!files) return;
    const picked = Array.from(files).slice(0, MAX_PHOTOS - photos.length);
    setPhotos([...photos, ...(await Promise.all(picked.map((f) => downscalePhoto(f))))]);
    setError(null);
  };

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setError(null);
    const chosen = items.filter((item) => (quantities[String(item.id)] ?? 0) > 0);
    if (chosen.length === 0) return setError({ code: "local", message: "Choose at least one item to return.", fields: { items: ["Choose at least one item to return."] } });
    if (reason === "") return setError({ code: "local", message: "Choose a reason.", fields: { reason: ["Choose a reason."] } });
    if (photos.length === 0) return setError({ code: "local", message: "Add at least one photo of the item.", fields: { photos: ["Add at least one photo of the item."] } });

    const form = new FormData();
    chosen.forEach((item, i) => {
      form.set(`items[${i}][order_item_id]`, String(item.id));
      form.set(`items[${i}][quantity]`, String(quantities[String(item.id)]));
    });
    form.set("reason", reason);
    form.set("details", details);
    photos.forEach((photo) => form.append("photos[]", photo, photo.name));
    setBusy(true);
    const r = await call<OrderView>(endpoint, { method: "POST", body: form });
    setBusy(false);
    if (!r.ok) return setError(r.error);
    onChange(r.data);
    setOpen(false);
    setDone(true);
    setQuantities({});
    setReason("");
    setDetails("");
    setPhotos([]);
  };

  const itemsError = error ? (Object.entries(error.fields ?? {}).find(([k]) => k === "items" || k.startsWith("items."))?.[1][0] ?? null) : null;
  const photosError = error ? (Object.entries(error.fields ?? {}).find(([k]) => k === "photos" || k.startsWith("photos."))?.[1][0] ?? null) : null;
  const reasonError = fieldError(error, "reason");
  const detailsError = fieldError(error, "details");
  const otherError = error && !itemsError && !photosError && !reasonError && !detailsError ? error.message : null;

  return (
    <section className="space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line" aria-labelledby={`${id}-h`}>
      <h2 id={`${id}-h`} className="font-display text-xl font-extrabold">
        Returns
      </h2>
      {done && (
        <p role="status" className="rounded-ctl bg-primary-soft p-3 text-sm">
          We’ve received your return request. Our team will check the photos and contact you.
        </p>
      )}

      {returns.requests.length > 0 && (
        <ul className="space-y-3">
          {returns.requests.map((r) => (
            <li key={r.reference} className="rounded-ctl p-3 text-sm ring-1 ring-line">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-semibold">{r.reference}</span>
                <span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${BADGE[r.status] ?? ""}`}>{r.status_label}</span>
              </div>
              <p className="mt-1 text-muted">
                {r.items.map((i) => `${i.quantity} × ${i.product_name}${i.variant_label ? ` (${i.variant_label})` : ""}`).join(", ")} · {r.reason} · {day.format(new Date(r.created_at))}
              </p>
              {r.status === "rejected" && r.rejection_reason && <p className="mt-1">Reason: {r.rejection_reason}</p>}
              {r.status === "approved" && <p className="mt-1">Approved. We’ll contact you to arrange the pickup and refund.</p>}
              {r.refund && (
                <p className="mt-1 font-semibold text-success">
                  Refunded {r.refund.amount.formatted} by {r.refund.method}
                  {r.refund.at && ` on ${day.format(new Date(r.refund.at))}`}
                </p>
              )}
            </li>
          ))}
        </ul>
      )}

      {returns.can_request && !open && (
        <div className="space-y-2 text-sm">
          {returns.window_ends_at && <p className="text-muted">You can request a return until {day.format(new Date(returns.window_ends_at))}.</p>}
          <button type="button" onClick={() => { setOpen(true); setDone(false); }} className="rounded-ctl border-2 border-primary px-4 py-2 font-semibold text-primary hover:bg-primary-soft">
            Request a return
          </button>
        </div>
      )}

      {returns.can_request && open && (
        <form onSubmit={submit} noValidate className="space-y-4 text-sm">
          <fieldset className="space-y-2" aria-describedby={itemsError ? `${id}-items-err` : undefined}>
            <legend className="mb-1 font-bold">Which items?</legend>
            {items.map((item) => {
              const key = String(item.id);
              const max = returns.returnable[key] ?? 0;
              return (
                <div key={key} className="flex items-center justify-between gap-3">
                  <label htmlFor={`${id}-q-${key}`}>
                    {item.product_name}
                    {item.variant_label && <span className="text-muted"> ({item.variant_label})</span>}
                  </label>
                  <select
                    id={`${id}-q-${key}`}
                    value={quantities[key] ?? 0}
                    onChange={(e) => { setQuantities({ ...quantities, [key]: Number(e.target.value) }); setError(null); }}
                    className="rounded-ctl border border-line bg-surface px-2 py-1.5"
                  >
                    {Array.from({ length: max + 1 }, (_, n) => (
                      <option key={n} value={n}>
                        {n}
                      </option>
                    ))}
                  </select>
                </div>
              );
            })}
            {itemsError && <p id={`${id}-items-err`} className="font-semibold text-danger">{itemsError}</p>}
          </fieldset>

          <div className="space-y-1">
            <label htmlFor={`${id}-reason`} className="block font-bold">Reason</label>
            <select
              id={`${id}-reason`}
              value={reason}
              onChange={(e) => { setReason(e.target.value); setError(null); }}
              aria-invalid={reasonError ? true : undefined}
              aria-describedby={reasonError ? `${id}-reason-err` : undefined}
              className="w-full rounded-ctl border border-line bg-surface px-3 py-2"
            >
              <option value="">Choose a reason</option>
              {returns.reasons.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </select>
            {reasonError && <p id={`${id}-reason-err`} className="font-semibold text-danger">{reasonError}</p>}
            <p className="text-muted">The delivery charge is refunded only when the item arrived damaged or was the wrong item.</p>
          </div>

          <div className="space-y-1">
            <label htmlFor={`${id}-details`} className="block font-bold">Details (optional)</label>
            <textarea
              id={`${id}-details`}
              value={details}
              maxLength={1000}
              rows={3}
              onChange={(e) => setDetails(e.target.value)}
              aria-describedby={detailsError ? `${id}-details-err` : undefined}
              className="w-full rounded-ctl border border-line bg-surface px-3 py-2"
            />
            {detailsError && <p id={`${id}-details-err`} className="font-semibold text-danger">{detailsError}</p>}
          </div>

          <div className="space-y-1">
            <label htmlFor={`${id}-photos`} className="block font-bold">Photos of the item (1 to {MAX_PHOTOS})</label>
            <input
              id={`${id}-photos`}
              type="file"
              accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
              multiple
              disabled={photos.length >= MAX_PHOTOS}
              onChange={(e) => { void pickPhotos(e.target.files); e.target.value = ""; }}
              aria-describedby={photosError ? `${id}-photos-err` : undefined}
              className="block w-full text-sm file:mr-3 file:rounded-ctl file:border-0 file:bg-primary-soft file:px-3 file:py-2 file:font-semibold file:text-primary"
            />
            {photos.length > 0 && (
              <ul className="space-y-1">
                {photos.map((photo, i) => (
                  <li key={`${photo.name}-${i}`} className="flex items-center justify-between gap-2">
                    <span className="truncate">{photo.name}</span>
                    <button type="button" onClick={() => setPhotos(photos.filter((_, j) => j !== i))} className="font-semibold text-danger hover:underline">
                      Remove<span className="sr-only"> {photo.name}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
            {photosError && <p id={`${id}-photos-err`} className="font-semibold text-danger">{photosError}</p>}
          </div>

          {otherError && <p role="alert" className="font-semibold text-danger">{otherError}</p>}
          <div className="flex flex-wrap gap-3">
            <button type="submit" disabled={busy} className="rounded-ctl bg-primary px-4 py-2 font-semibold text-on-primary hover:opacity-90 disabled:opacity-50">
              {busy ? "Sending…" : "Send return request"}
            </button>
            <button type="button" onClick={() => { setOpen(false); setError(null); }} className="rounded-ctl px-4 py-2 font-semibold text-muted hover:underline">
              Cancel
            </button>
          </div>
        </form>
      )}
    </section>
  );
}
