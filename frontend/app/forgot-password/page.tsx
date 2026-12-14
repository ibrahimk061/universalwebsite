import type { Metadata } from "next";
import { Suspense } from "react";
import { ForgotPasswordForm } from "@/components/account/PasswordForms";

export const metadata: Metadata = { title: "Forgot password", robots: { index: false, follow: false } };

export default function Page() {
  return (
    <div className="mx-auto max-w-md space-y-6 px-4 py-10">
      <h1 className="font-display text-3xl font-extrabold">Forgot your password?</h1>
      <Suspense fallback={<div className="h-80 animate-pulse rounded-crd bg-primary-soft" />}>
        <ForgotPasswordForm />
      </Suspense>
    </div>
  );
}
