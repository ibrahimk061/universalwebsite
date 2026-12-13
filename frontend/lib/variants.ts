import type { ProductVariant } from "@/lib/api/types";

export type Selection = Record<string, string>;
export type ValueState = "in_stock" | "out_of_stock" | "unavailable";

/** The variant matching every chosen option, once all variation attributes are chosen. */
export function matchVariant(variants: ProductVariant[], attributeSlugs: string[], selected: Selection): ProductVariant | null {
  if (variants.length === 1 && attributeSlugs.length === 0) return variants[0];
  if (attributeSlugs.some((slug) => selected[slug] === undefined)) return null;
  return variants.find((v) => attributeSlugs.every((slug) => v.options[slug] === selected[slug])) ?? null;
}

/**
 * Whether choosing `value` for `attribute` (keeping the other choices) leads
 * to an orderable variant, only out-of-stock ones, or none at all.
 */
export function valueState(variants: ProductVariant[], selected: Selection, attribute: string, value: string): ValueState {
  const candidates = variants.filter(
    (v) =>
      v.options[attribute] === value &&
      Object.entries(selected).every(([slug, chosen]) => slug === attribute || v.options[slug] === chosen),
  );
  if (candidates.length === 0) return "unavailable";
  return candidates.some((v) => v.availability === "in_stock") ? "in_stock" : "out_of_stock";
}

/**
 * Apply a click: set the value, then drop other choices that no longer
 * combine with it (so the visitor never lands on an impossible combination).
 */
export function choose(variants: ProductVariant[], selected: Selection, attribute: string, value: string): Selection {
  const next: Selection = { ...selected, [attribute]: value };
  for (const slug of Object.keys(next)) {
    if (slug !== attribute && valueState(variants, next, slug, next[slug]) === "unavailable") {
      delete next[slug];
    }
  }
  return next;
}
