import type { Metadata } from "next";
import { CheckoutForm } from "@/components/checkout/CheckoutForm";
import { getAppearance } from "@/lib/appearance";
import { getShippingAreas } from "@/lib/catalog";

export const metadata: Metadata = { title: "Checkout", robots: { index: false, follow: false } };

export default async function CheckoutPage() {
  const [areas, appearance] = await Promise.all([getShippingAreas(), getAppearance()]);
  return (
    <div className="mx-auto max-w-6xl space-y-6 px-4 py-8">
      <h1 className="font-display text-3xl font-extrabold">Checkout</h1>
      <CheckoutForm areas={areas} gateways={appearance?.payment_methods ?? []} />
    </div>
  );
}
