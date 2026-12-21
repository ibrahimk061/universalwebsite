"use client";

import Link from "next/link";
import { useEffect, useId, useState } from "react";
import { FormAlert, FormField, inputClass } from "@/components/account/FormField";
import type { ApiErrorEnvelope, ReviewableProduct } from "@/lib/api/types";
import { call, fieldError } from "@/lib/cart-client";
import { reviewProblems } from "@/lib/reviews";

type State = "loading" | "guest" | "can-review" | "cannot" | "sent";

const LABELS = ["", "Poor", "Fair", "Good", "Very good", "Excellent"];

/**
 * Review form, shown only to signed-in customers whose delivered order held this
 * product and who haven't reviewed it yet (the server checks again on submit).
 */
export function ReviewForm({ productId, productName, returnTo }: { productId: number; productName: string; returnTo: string }) {
  const uid = useId();
  const [state, setState] = useState<State>("loading");
  const [rating, setRating] = useState(0);
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  const [problems, setProblems] = useState<Partial<Record<"rating" | "title" | "body", string>>>({});
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    call<ReviewableProduct[]>("/api/me/reviewable/").then((r) => {
      if (r.ok) setState(r.data.some((p) => p.id === productId) ? "can-review" : "cannot");
      else setState(r.status === 401 ? "guest" : "cannot");
    });
  }, [productId]);

  // Links from the account page point at #write-review, which only exists once the check above is done.
  useEffect(() => {
    if (state === "can-review" && window.location.hash === "#write-review") {
      document.getElementById("write-review")?.scrollIntoView({ block: "start" });
      document.querySelector<HTMLInputElement>('#write-review input[name="rating"]')?.focus({ preventScroll: true });
    }
  }, [state]);

  if (state === "loading" || state === "cannot") return null;

  if (state === "guest") {
    return (
      <p className="text-sm text-muted">
        Bought this?{" "}
        <Link href={`/login/?next=${encodeURIComponent(`${returnTo}#write-review`)}`} className="font-semibold text-primary underline">
          Sign in
        </Link>{" "}
        to review it once your order has been delivered.
      </p>
    );
  }

  if (state === "sent") {
    return (
      <p role="status" className="rounded-crd bg-success/10 p-5 font-semibold text-success">
        Thank you! Your review will appear here once our team has checked it.
      </p>
    );
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const found = reviewProblems({ rating, title, body });
    setProblems(found);
    setError(null);
    if (Object.keys(found).length > 0) return;
    setBusy(true);
    const r = await call<{ id: number; status: string }>("/api/me/reviews/", {
      method: "POST",
      body: { product_id: productId, rating, title: title.trim(), body: body.trim() },
    });
    setBusy(false);
    if (r.ok) setState("sent");
    else if (r.status === 401) setState("guest");
    else setError(r.error);
  };

  const ratingError = problems.rating ?? fieldError(error, "rating");
  const titleError = problems.title ?? fieldError(error, "title");
  const bodyError = problems.body ?? fieldError(error, "body");
  const formError = fieldError(error, "product_id") ?? (error && !error.fields ? error.message : null);

  return (
    <form id="write-review" onSubmit={submit} noValidate className="scroll-mt-24 space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line">
      <h3 className="font-display text-xl font-extrabold">Write a review</h3>
      <p className="text-sm text-muted">Tell other parents what you think of {productName}. Reviews are checked by our team before they appear.</p>
      <FormAlert text={formError} />
      <fieldset aria-describedby={`${uid}rating-error`}>
        <legend className="mb-1 font-semibold">Your rating</legend>
        <div className="flex gap-1">
          {[1, 2, 3, 4, 5].map((n) => (
            <label key={n} className="cursor-pointer">
              <input type="radio" name="rating" value={n} checked={rating === n} onChange={() => setRating(n)} className="peer sr-only" />
              <span className="sr-only">
                {n} {n === 1 ? "star" : "stars"}, {LABELS[n]}
              </span>
              <svg
                viewBox="0 0 24 24"
                aria-hidden="true"
                className={`size-9 rounded-ctl p-0.5 text-warning peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary ${n <= rating ? "" : "opacity-30"}`}
              >
                <path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z" fill="currentColor" />
              </svg>
            </label>
          ))}
          {rating > 0 && <span className="self-center pl-2 text-sm font-semibold">{LABELS[rating]}</span>}
        </div>
        <p id={`${uid}rating-error`} className="text-sm font-semibold text-danger" aria-live="polite">
          {ratingError ?? ""}
        </p>
      </fieldset>
      <FormField id={`${uid}title`} label="Title (optional)" error={titleError}>
        <input
          id={`${uid}title`}
          value={title}
          onChange={(e) => setTitle(e.target.value)}
          maxLength={100}
          aria-invalid={titleError ? true : undefined}
          aria-describedby={`${uid}title-error`}
          className={inputClass}
        />
      </FormField>
      <FormField id={`${uid}body`} label="Your review" hint="At least 10 characters." error={bodyError}>
        <textarea
          id={`${uid}body`}
          value={body}
          onChange={(e) => setBody(e.target.value)}
          rows={5}
          maxLength={2000}
          aria-invalid={bodyError ? true : undefined}
          aria-describedby={`${uid}body-hint ${uid}body-error`}
          className={`${inputClass} h-auto py-2`}
        />
      </FormField>
      <button type="submit" disabled={busy} className="btn w-full disabled:opacity-50">
        {busy ? "Sending…" : "Submit review"}
      </button>
    </form>
  );
}
