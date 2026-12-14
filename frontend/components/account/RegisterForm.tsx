"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useId, useState } from "react";
import { FormAlert, FormField, inputClass } from "@/components/account/FormField";
import { passwordProblem, refreshCartBadge, safeNext } from "@/lib/account-client";
import type { ApiErrorEnvelope, Customer } from "@/lib/api/types";
import { call, fieldError, isBdMobile } from "@/lib/cart-client";

type Form = { name: string; phone: string; email: string; password: string; password_confirmation: string };

/** Create an account: name, Bangladesh mobile, optional email and a password. */
export function RegisterForm() {
  const uid = useId();
  const f = (name: string) => `${uid}${name}`;
  const router = useRouter();
  const next = safeNext(useSearchParams().get("next"));
  const [form, setForm] = useState<Form>({ name: "", phone: "", email: "", password: "", password_confirmation: "" });
  const [local, setLocal] = useState<Partial<Record<keyof Form, string>>>({});
  const [error, setError] = useState<ApiErrorEnvelope["error"] | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (field: keyof Form, value: string) => setForm((f) => ({ ...f, [field]: value }));
  const err = (field: keyof Form) => local[field] ?? fieldError(error, field);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    const problems: Partial<Record<keyof Form, string>> = {};
    if (form.name.trim() === "") problems.name = "Enter your name.";
    if (!isBdMobile(form.phone)) problems.phone = "Enter a Bangladesh mobile number, e.g. 01712345678.";
    if (form.email.trim() !== "" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) problems.email = "Enter a valid email or leave it empty.";
    const pw = passwordProblem(form.password);
    if (pw) problems.password = pw;
    else if (form.password !== form.password_confirmation) problems.password_confirmation = "The passwords do not match.";
    setLocal(problems);
    setError(null);
    if (Object.keys(problems).length > 0) return;

    setBusy(true);
    const r = await call<{ customer: Customer }>("/api/auth/register/", {
      method: "POST",
      body: { ...form, name: form.name.trim(), phone: form.phone.trim(), email: form.email.trim() },
    });
    if (!r.ok) {
      setBusy(false);
      setError(r.status === 429 ? { code: "too_many", message: "Too many attempts. Please wait a minute and try again." } : r.error);
      return;
    }
    await refreshCartBadge();
    router.replace(next);
    router.refresh();
  };

  const fieldsWithErrors = (["name", "phone", "email", "password", "password_confirmation"] as const).some((f) => fieldError(error, f));
  return (
    <form onSubmit={submit} noValidate className="space-y-4 rounded-crd bg-surface p-6 ring-1 ring-line">
      <FormAlert text={error && !fieldsWithErrors ? error.message : null} />
      <FormField id={f("name")} label="Full name" error={err("name")}>
        <input id={f("name")} autoComplete="name" value={form.name} onChange={(e) => set("name", e.target.value)} aria-invalid={!!err("name")} aria-describedby={`${f("name-error")}`} className={inputClass} />
      </FormField>
      <FormField id={f("phone")} label="Mobile number" hint="You sign in with this number." error={err("phone")}>
        <input id={f("phone")} type="tel" inputMode="tel" autoComplete="tel" placeholder="01XXXXXXXXX" value={form.phone} onChange={(e) => set("phone", e.target.value)} aria-invalid={!!err("phone")} aria-describedby={`${f("phone-hint")} ${f("phone-error")}`} className={inputClass} />
      </FormField>
      <FormField id={f("email")} label="Email (optional)" hint="Needed if you ever want to reset your password by email." error={err("email")}>
        <input id={f("email")} type="email" autoComplete="email" value={form.email} onChange={(e) => set("email", e.target.value)} aria-invalid={!!err("email")} aria-describedby={`${f("email-hint")} ${f("email-error")}`} className={inputClass} />
      </FormField>
      <FormField id={f("password")} label="Password" hint="At least 8 characters with letters and numbers." error={err("password")}>
        <input id={f("password")} type="password" autoComplete="new-password" value={form.password} onChange={(e) => set("password", e.target.value)} aria-invalid={!!err("password")} aria-describedby={`${f("password-hint")} ${f("password-error")}`} className={inputClass} />
      </FormField>
      <FormField id={f("password_confirmation")} label="Repeat password" error={err("password_confirmation")}>
        <input id={f("password_confirmation")} type="password" autoComplete="new-password" value={form.password_confirmation} onChange={(e) => set("password_confirmation", e.target.value)} aria-invalid={!!err("password_confirmation")} aria-describedby={`${f("password_confirmation-error")}`} className={inputClass} />
      </FormField>
      <button type="submit" disabled={busy} className="btn w-full disabled:opacity-50">
        {busy ? "Creating your account…" : "Create account"}
      </button>
      <p className="text-sm">
        Already have an account?{" "}
        <Link href={`/login/?next=${encodeURIComponent(next)}`} className="font-semibold text-primary underline">
          Sign in
        </Link>
      </p>
    </form>
  );
}
