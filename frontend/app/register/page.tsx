import type { Metadata } from "next";
import { Suspense } from "react";
import { RegisterForm } from "@/components/account/RegisterForm";

export const metadata: Metadata = { title: "Create an account", robots: { index: false, follow: false } };

export default function Page() {
  return (
    <div className="mx-auto max-w-md space-y-6 px-4 py-10">
      <h1 className="font-display text-3xl font-extrabold">Create an account</h1>
      <Suspense fallback={<div className="h-80 animate-pulse rounded-crd bg-primary-soft" />}>
        <RegisterForm />
      </Suspense>
    </div>
  );
}
