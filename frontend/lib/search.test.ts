import { describe, expect, it } from "vitest";
import { cleanTerm, isSearchable, parseSearch, searchHref } from "./search";

const params = (qs: string) => new URLSearchParams(qs);

describe("parseSearch", () => {
  it("reads a full query", () => {
    expect(
      parseSearch(
        params("q=%20cotton%20%20romper%20&sort=price_asc&in_stock=1&page=3"),
      ),
    ).toEqual({
      q: "cotton romper",
      sort: "price_asc",
      inStock: true,
      page: 3,
    });
  });

  it("drops unknown or malformed values", () => {
    expect(
      parseSearch(params("q=x&sort=best_selling&in_stock=yes&page=-2")),
    ).toEqual({ q: "x", sort: "relevance", inStock: false, page: 1 });
    expect(parseSearch(params("q=a&page=99999")).page).toBe(1);
    expect(parseSearch(params("q=a&page=500")).page).toBe(100);
  });

  it("caps the term length", () => {
    expect(cleanTerm("a".repeat(150))).toHaveLength(100);
  });
});

describe("isSearchable", () => {
  it("needs 2 to 100 characters", () => {
    expect(isSearchable("a")).toBe(false);
    expect(isSearchable("ab")).toBe(true);
  });
});

describe("searchHref", () => {
  it("leaves defaults out and changes fields", () => {
    const s = parseSearch(params("q=romper&sort=newest&page=2"));
    expect(searchHref(s)).toBe("/search/?q=romper&sort=newest&page=2");
    expect(searchHref(s, { page: 1, sort: "relevance" })).toBe(
      "/search/?q=romper",
    );
    expect(searchHref({ ...s, q: "bib & bottle" }, { page: 1 })).toBe(
      "/search/?q=bib+%26+bottle&sort=newest",
    );
  });
});
