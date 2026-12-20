import { describe, expect, it } from "vitest";
import type { ProductVariant } from "./api/types";
import { choose, matchVariant, valueState } from "./variants";

const money = (amount: number) => ({ amount, currency: "BDT", formatted: `৳${amount / 100}` });
const v = (id: number, size: string, colour: string, inStock = true): ProductVariant => ({
  id,
  sku: `SKU-${id}`,
  options: { size, colour },
  label: `${size} / ${colour}`,
  price: money(100000),
  regular_price: money(100000),
  sale_ends_at: null,
  availability: inStock ? "in_stock" : "out_of_stock",
  max_qty: 5,
  image_id: null,
});

const variants = [v(1, "0-3m", "pink"), v(2, "0-3m", "blue", false), v(3, "3-6m", "pink")];
const slugs = ["size", "colour"];

describe("matchVariant", () => {
  it("needs every option before matching", () => {
    expect(matchVariant(variants, slugs, { size: "0-3m" })).toBeNull();
    expect(matchVariant(variants, slugs, { size: "0-3m", colour: "blue" })?.id).toBe(2);
    expect(matchVariant(variants, slugs, { size: "3-6m", colour: "blue" })).toBeNull();
  });

  it("returns the only variant of a simple product", () => {
    expect(matchVariant([variants[0]], [], {})?.id).toBe(1);
  });
});

describe("valueState", () => {
  it("marks values as in stock, out of stock or impossible given other choices", () => {
    expect(valueState(variants, { size: "0-3m" }, "colour", "pink")).toBe("in_stock");
    expect(valueState(variants, { size: "0-3m" }, "colour", "blue")).toBe("out_of_stock");
    expect(valueState(variants, { size: "3-6m" }, "colour", "blue")).toBe("unavailable");
    expect(valueState(variants, {}, "size", "3-6m")).toBe("in_stock");
  });
});

describe("choose", () => {
  it("drops choices that no longer combine", () => {
    expect(choose(variants, { size: "0-3m", colour: "blue" }, "size", "3-6m")).toEqual({ size: "3-6m" });
    expect(choose(variants, { size: "0-3m" }, "colour", "pink")).toEqual({ size: "0-3m", colour: "pink" });
  });
});
