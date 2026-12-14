"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useId, useState } from "react";
import { FormAlert, FormField, inputClass } from "@/components/account/FormField";
import { refreshCartBadge, safeNext } from "@/lib/account-client";
import type { Customer } from "@/lib/api/types";
import { call, fieldError } from "@/lib/cart-client";
import type { ApiErrorEnvelope } from "@/lib/api/types";

/** Sign in with mobile number (or email) and password. */
export function LoginForm() {
  const uid = useId();
  const f = (name: string) => `${uid}${name}`;
  const router = useRouter();
  const next = safeNext(useSearchParams().get("next"));
  const [login, setLogin] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (login.trim() === "" || password === "") {
      setError({ code: "validation_failed", message: "Enter your mobile number and password." });
      return;
    }
    setBusy(true);
    const r = await call<{ customer: Customer }>("/api/auth/login/", { method: "POST", body: { login: login.trim(), password } });
    if (!r.ok) {
      setBusy(false);
      setError(r.status === 429 ? { code: "too_many", message: "Too many attempts. Please wait a minute and try again." } : r.error);
      return;
    }
    await refreshCartBadge();
    router.replace(next);
    router.refresh();
  };

  const loginError = fieldError(error, "login");
  return (
    <form onSubmit={submit} noValidate className="space-y-4 rounded-crd bg-surface p-6 ring-1 ring-line">
      <FormAlert text={error && !loginError && !fieldError(error, "password") ? error.message : null} />
      <FormField id={f("login")} label="Mobile number or email" error={loginError}>
        <input id={f("login")} autoComplete="username" inputMode="email" value={login} onChange={(e) => setLogin(e.target.value)} aria-invalid={!!loginError} aria-describedby={`${f("login-error")}`} className={inputClass} />
      </FormField>
      <FormField id={f("password")} label="Password" error={fieldError(error, "password")}>
        <input id={f("password")} type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} aria-describedby={`${f("password-error")}`} className={inputClass} />
      </FormField>
      <button type="submit" disabled={busy} className="btn w-full disabled:opacity-50">
        {busy ? "Signing in…" : "Sign in"}
      </button>
      <div className="flex flex-wrap justify-between gap-2 text-sm">
        <Link href="/forgot-password/" className="font-semibold text-primary underline">
          Forgot password?
        </Link>
        <Link href={`/register/?next=${encodeURIComponent(next)}`} className="font-semibold text-primary underline">
          Create an account
        </Link>
      </div>
    </form>
  );
}
