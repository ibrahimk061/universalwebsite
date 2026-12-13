import type { Metadata } from "next";
import { Suspense } from "react";
import { OrderStatus } from "@/components/order/OrderStatus";

export const metadata: Metadata = { title: "Your order", robots: { index: false, follow: false }, referrer: "no-referrer" };

// The order and its access token are read in the browser, so this page is one static shell for every order.
export function generateStaticParams(): { reference: string }[] {
  return [{ reference: "order" }];
}

export default function OrderPage() {
  return (
    <div className="mx-auto max-w-6xl space-y-6 px-4 py-8">
      <h1 className="font-display text-3xl font-extrabold">Your order</h1>
      <Suspense fallback={<div className="h-96 animate-pulse rounded-crd bg-primary-soft" />}>
        <OrderStatus />
      </Suspense>
    </div>
  );
}
