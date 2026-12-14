import type { ReactNode } from "react";

export const inputClass = "h-12 w-full rounded-ctl border border-line bg-surface px-3 aria-[invalid=true]:border-danger";

/** Label, optional hint, the input and its error, linked for screen readers via ids `${id}-hint` / `${id}-error`. */
export function FormField({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string | null; children: ReactNode }) {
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
      <p id={`${id}-error`} className="text-sm font-semibold text-danger" aria-live="polite">
        {error ?? ""}
      </p>
    </div>
  );
}

export function FormAlert({ text }: { text: string | null }) {
  if (!text) return null;
  return (
    <p role="alert" className="rounded-ctl bg-danger/10 px-4 py-3 font-semibold text-danger">
      {text}
    </p>
  );
}

export const secondaryButton =
  "inline-flex min-h-11 items-center justify-center rounded-ctl border-2 border-primary px-4 font-semibold text-primary hover:bg-primary-soft";
