import type { CartItem, Crumb, Money, OrderView, ProductCard, ProductDetail, ProductVariant } from "@/lib/api/types";

/**
 * GA4 e-commerce event builders (docs/TRACKING.md §2). Pure functions: every
 * value comes from API data (paisa → decimal only here). No personal data.
 */
export type TrackItem = {
  item_id: string;
  item_name: string;
  item_variant?: string;
  item_brand?: string;
  item_category?: string;
  item_category2?: string;
  item_category3?: string;
  item_list_name?: string;
  index?: number;
  price: number;
  discount?: number;
  quantity: number;
};

export type EcommerceParams = {
  currency: string;
  value?: number;
  items: TrackItem[];
  item_list_name?: string;
  transaction_id?: string;
  shipping?: number;
  tax?: number;
  coupon?: string;
  payment_type?: string;
  shipping_tier?: string;
};

/** Paisa (integer) to a 2-decimal number, without float drift. */
export function decimal(money: Money | number): number {
  const paisa = typeof money === "number" ? money : money.amount;
  return Math.round(paisa) / 100;
}

function categories(breadcrumb: Crumb[] | undefined): Pick<TrackItem, "item_category" | "item_category2" | "item_category3"> {
  // The API breadcrumb is categories… › product; keep only the categories.
  const names = (breadcrumb ?? []).slice(0, -1).map((c) => c.name);
  const out: Pick<TrackItem, "item_category" | "item_category2" | "item_category3"> = {};
  if (names[0]) out.item_category = names[0];
  if (names[1]) out.item_category2 = names[1];
  if (names[2]) out.item_category3 = names[2];
  return out;
}

export function variantItem(
  product: Pick<ProductDetail, "name" | "brand" | "breadcrumb">,
  variant: ProductVariant,
  quantity = 1,
): TrackItem {
  const discount = variant.regular_price.amount - variant.price.amount;
  return {
    item_id: variant.sku,
    item_name: product.name,
    ...(variant.label ? { item_variant: variant.label } : {}),
    ...(product.brand ? { item_brand: product.brand.name } : {}),
    ...categories(product.breadcrumb),
    price: decimal(variant.price),
    ...(discount > 0 ? { discount: decimal(discount) } : {}),
    quantity,
  };
}

/** A product before a variant is chosen: its lowest price, keyed by product id. */
export function productItem(product: Pick<ProductCard, "id" | "name" | "brand" | "price">, extra: Partial<TrackItem> = {}): TrackItem {
  const discount = product.price.regular_min.amount - product.price.min.amount;
  return {
    item_id: `P${product.id}`,
    item_name: product.name,
    ...(product.brand ? { item_brand: product.brand.name } : {}),
    price: decimal(product.price.min),
    ...(discount > 0 ? { discount: decimal(discount) } : {}),
    quantity: 1,
    ...extra,
  };
}

export function cartItem(item: Pick<CartItem, "sku" | "product_name" | "variant_label" | "unit_price" | "quantity">, quantity = item.quantity): TrackItem {
  return {
    item_id: item.sku,
    item_name: item.product_name,
    ...(item.variant_label ? { item_variant: item.variant_label } : {}),
    price: decimal(item.unit_price),
    quantity,
  };
}

export function listParams(currency: string, listName: string, products: ProductCard[]): EcommerceParams {
  return {
    currency,
    item_list_name: listName,
    items: products.map((p, index) => productItem(p, { item_list_name: listName, index })),
  };
}

export function cartParams(currency: string, items: CartItem[], total: Money): EcommerceParams {
  return { currency, value: decimal(total), items: items.map((i) => cartItem(i)) };
}

/** purchase: transaction_id = order reference = the Pixel/CAPI event_id (de-duplication). */
export function purchaseParams(order: OrderView): EcommerceParams {
  return {
    currency: order.totals.total.currency,
    transaction_id: order.reference,
    value: decimal(order.totals.total),
    shipping: decimal(order.totals.shipping),
    tax: decimal(order.totals.vat),
    payment_type: order.payment_method,
    ...(order.coupon ? { coupon: order.coupon } : {}),
    items: order.items.map((i) => cartItem(i)),
  };
}

/** GA4 event name → Meta Pixel standard event (only those with a Pixel equivalent). */
export const PIXEL_EVENTS: Record<string, string> = {
  view_item: "ViewContent",
  add_to_cart: "AddToCart",
  begin_checkout: "InitiateCheckout",
  add_payment_info: "AddPaymentInfo",
  purchase: "Purchase",
  search: "Search",
  sign_up: "CompleteRegistration",
};

/** Pixel parameters for the same event, built from the same numbers. */
export function pixelParams(params: EcommerceParams | { search_term: string }): Record<string, unknown> {
  if ("search_term" in params) return { search_string: params.search_term };
  return {
    currency: params.currency,
    ...(params.value !== undefined ? { value: params.value } : {}),
    content_type: "product",
    content_ids: params.items.map((i) => i.item_id),
    contents: params.items.map((i) => ({ id: i.item_id, quantity: i.quantity, item_price: i.price })),
    num_items: params.items.reduce((n, i) => n + i.quantity, 0),
  };
}
