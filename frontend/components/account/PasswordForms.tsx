"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useId, useState } from "react";
import { FormAlert, FormField, inputClass } from "@/components/account/FormField";
import { passwordProblem } from "@/lib/account-client";
import type { ApiErrorEnvelope } from "@/lib/api/types";
import { call, fieldError } from "@/lib/cart-client";

/** Ask for a reset link by email. The answer is the same whether or not the email has an account. */
export function ForgotPasswordForm() {
  const uid = useId();
  const f = (name: string) => `${uid}${name}`;
  const [email, setEmail] = useState("");
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) {
      setError("Enter the email address on your account.");
      return;
    }
    setBusy(true);
    const r = await call<unknown>("/api/auth/password/forgot/", { method: "POST", body: { email: email.trim() } });
    setBusy(false);
    if (r.ok) setSent(true);
    else setError(r.status === 429 ? "Too many attempts. Please wait a minute and try again." : r.error.message);
  };

  if (sent) {
    return (
      <p role="status" className="rounded-crd bg-surface p-6 ring-1 ring-line">
        If an account uses {email.trim()}, we have sent it a link to choose a new password. The link works for 60 minutes. No email? Check your spam
        folder, or contact us.
      </p>
    );
  }
  return (
    <form onSubmit={submit} noValidate className="space-y-4 rounded-crd bg-surface p-6 ring-1 ring-line">
      <FormField id={f("email")} label="Email" hint="No email on your account? Please contact us to reset your password." error={error}>
        <input id={f("email")} type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} aria-invalid={!!error} aria-describedby={`${f("email-hint")} ${f("email-error")}`} className={inputClass} />
      </FormField>
      <button type="submit" disabled={busy} className="btn w-full disabled:opacity-50">
        {busy ? "Sending…" : "Send reset link"}
      </button>
    </form>
  );
}

/** Choose a new password from the emailed link (/reset-password/?token=…&email=…). */
export function ResetPasswordForm() {
  const uid = useId();
  const f = (name: string) => `${uid}${name}`;
  const params = useSearchParams();
  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [local, setLocal] = useState<string | null>(null);
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);

  if (token === "" || email === "") {
    return (
      <p role="alert" className="rounded-crd bg-surface p-6 ring-1 ring-line">
        This link is incomplete. Please open the link from the email again, or{" "}
        <Link href="/forgot-password/" className="font-semibold text-primary underline">
          ask for a new one
        </Link>
        .
      </p>
    );
  }
  if (done) {
    return (
      <p role="status" className="rounded-crd bg-surface p-6 ring-1 ring-line">
        Your password is changed and you are signed out everywhere.{" "}
        <Link href="/login/" className="font-semibold text-primary underline">
          Sign in
        </Link>{" "}
        with the new password.
      </p>
    );
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const problem = passwordProblem(password) ?? (password !== confirmation ? "The passwords do not match." : null);
    setLocal(problem);
    if (problem) return;
    setBusy(true);
    const r = await call<unknown>("/api/auth/password/reset/", { method: "POST", body: { token, email, password, password_confirmation: confirmation } });
    setBusy(false);
    if (r.ok) setDone(true);
    else setError(r.error);
  };

  const pwError = local ?? fieldError(error, "password");
  const linkError = fieldError(error, "email") ?? fieldError(error, "token");
  return (
    <form onSubmit={submit} noValidate className="space-y-4 rounded-crd bg-surface p-6 ring-1 ring-line">
      <FormAlert text={linkError ? "This reset link has expired or was already used. Please ask for a new one." : error && !pwError ? error.message : null} />
      <FormField id={f("password")} label="New password" hint="At least 8 characters with letters and numbers." error={pwError}>
        <input id={f("password")} type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} aria-invalid={!!pwError} aria-describedby={`${f("password-hint")} ${f("password-error")}`} className={inputClass} />
      </FormField>
      <FormField id={f("password_confirmation")} label="Repeat new password">
        <input id={f("password_confirmation")} type="password" autoComplete="new-password" value={confirmation} onChange={(e) => setConfirmation(e.target.value)} className={inputClass} />
      </FormField>
      <button type="submit" disabled={busy} className="btn w-full disabled:opacity-50">
        {busy ? "Saving…" : "Save new password"}
      </button>
    </form>
  );
}
