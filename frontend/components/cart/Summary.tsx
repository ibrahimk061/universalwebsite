import type { Totals } from "@/lib/api/types";

/** Order totals exactly as the server computed them (VAT added on top, D-12). */
export function Summary({ totals, shippingLabel }: { totals: Totals; shippingLabel?: string }) {
  return (
    <dl className="space-y-2 text-sm">
      <div className="flex justify-between">
        <dt>Subtotal</dt>
        <dd className="font-semibold">{totals.subtotal.formatted}</dd>
      </div>
      {totals.discount.amount > 0 && (
        <div className="flex justify-between text-success">
          <dt>Discount</dt>
          <dd>−{totals.discount.formatted}</dd>
        </div>
      )}
      <div className="flex justify-between">
        <dt>VAT</dt>
        <dd>{totals.vat.formatted}</dd>
      </div>
      <div className="flex justify-between">
        <dt>Delivery</dt>
        <dd>{totals.shipping ? totals.shipping.formatted : (shippingLabel ?? "Calculated at checkout")}</dd>
      </div>
      <div className="flex justify-between border-t border-line pt-3 text-base">
        <dt className="font-bold">Total</dt>
        <dd className="font-display text-xl font-extrabold text-primary">{totals.total.formatted}</dd>
      </div>
    </dl>
  );
}
