import { describe, expect, it } from "vitest";
import type { CartItem, Money, OrderView, ProductCard, ProductVariant } from "@/lib/api/types";
import { cartItem, decimal, listParams, pixelParams, purchaseParams, variantItem } from "@/lib/tracking/events";

const money = (amount: number): Money => ({ amount, currency: "BDT", formatted: "" });

const variant: ProductVariant = {
  id: 7,
  sku: "BB-RMP-PK03",
  options: {},
  label: "0-3M / Pink",
  price: money(110000),
  regular_price: money(125000),
  sale_ends_at: null,
  availability: "in_stock",
  max_qty: 5,
  image_id: null,
};

describe("tracking events", () => {
  it("converts paisa to decimals without float drift", () => {
    expect(decimal(money(125050))).toBe(1250.5);
    expect(decimal(30)).toBe(0.3);
  });

  it("maps a variant with categories, brand and discount", () => {
    const item = variantItem(
      { name: "Cotton Romper", brand: { name: "Bubelle", slug: "bubelle" }, breadcrumb: [{ name: "Baby", url: "/baby/" }, { name: "Clothing", url: "/baby/clothing/" }, { name: "Cotton Romper", url: "/cotton-romper/" }] },
      variant,
      2,
    );
    expect(item).toEqual({
      item_id: "BB-RMP-PK03",
      item_name: "Cotton Romper",
      item_variant: "0-3M / Pink",
      item_brand: "Bubelle",
      item_category: "Baby",
      item_category2: "Clothing",
      price: 1100,
      discount: 150,
      quantity: 2,
    });
  });

  it("numbers list items and builds the purchase from the order only", () => {
    const card = { id: 3, name: "Bottle", brand: null, price: { min: money(36000), max: money(36000), regular_min: money(45000) } } as unknown as ProductCard;
    expect(listParams("BDT", "Category: Baby", [card, card]).items.map((i) => [i.item_id, i.index, i.discount])).toEqual([
      ["P3", 0, 90],
      ["P3", 1, 90],
    ]);

    const order = {
      reference: "BB-7K3Q9M",
      payment_method: "cod",
      customer: { name: "Private Name", phone: "017*****78" },
      items: [{ product_name: "Bottle", variant_label: null, sku: "BTL-1", quantity: 2, unit_price: money(36000) }],
      totals: { subtotal: money(72000), vat: money(3600), discount: money(0), shipping: money(6000), total: money(81600) },
    } as unknown as OrderView;
    const purchase = purchaseParams(order);
    expect(purchase).toMatchObject({ transaction_id: "BB-7K3Q9M", value: 816, tax: 36, shipping: 60, currency: "BDT", payment_type: "cod" });
    // No personal data reaches analytics.
    expect(JSON.stringify(purchase)).not.toMatch(/Private Name|017/);
    expect(pixelParams(purchase)).toMatchObject({ value: 816, content_ids: ["BTL-1"], num_items: 2 });
  });

  it("uses the cart line price and the changed quantity", () => {
    const line = { sku: "S1", product_name: "Cap", variant_label: null, unit_price: money(75000), quantity: 3 } as CartItem;
    expect(cartItem(line, 1)).toEqual({ item_id: "S1", item_name: "Cap", price: 750, quantity: 1 });
  });
});
