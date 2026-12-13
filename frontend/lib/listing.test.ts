import { describe, expect, it } from "vitest";
import { apiQuery, isDefaultListing, listingHref, pageWindow, parseListing } from "./listing";

describe("parseListing", () => {
  it("reads filters, sort and page from the URL", () => {
    const q = parseListing(
      { brand: ["acme", "Zed"], size: "3-6m,0-3m", min: "500", max: "1500", in_stock: "1", sort: "price_asc", page: "2" },
      ["size", "colour"],
    );
    expect(q).toEqual({
      brands: ["acme", "zed"],
      attrs: { size: ["0-3m", "3-6m"] },
      min: 500,
      max: 1500,
      inStock: true,
      sort: "price_asc",
      page: 2,
    });
    expect(isDefaultListing(q)).toBe(false);
  });

  it("drops unknown keys and malformed values", () => {
    const q = parseListing(
      { brand: "<script>", colour: "red", evil: "x", min: "-5", max: "1e9", sort: "random", page: "0" },
      ["size"],
    );
    expect(q.brands).toEqual([]);
    expect(q.attrs).toEqual({});
    expect(q.min).toBeNull();
    expect(q.max).toBeNull();
    expect(q.sort).toBeNull();
    expect(q.page).toBe(1);
    expect(isDefaultListing(q)).toBe(true);
  });

  it("swaps a reversed price range", () => {
    const q = parseListing({ min: "900", max: "100" }, []);
    expect([q.min, q.max]).toEqual([100, 900]);
  });
});

describe("apiQuery and listingHref", () => {
  const q = parseListing({ brand: "acme", size: "0-3m", min: "500", sort: "newest", page: "3" }, ["size"]);

  it("builds the API query with prices in paisa", () => {
    const p = new URLSearchParams(apiQuery("baby/clothing", q));
    expect(p.get("category")).toBe("baby/clothing");
    expect(p.get("brand")).toBe("acme");
    expect(p.get("attr[size]")).toBe("0-3m");
    expect(p.get("price_min")).toBe("50000");
    expect(p.get("page")).toBe("3");
    expect(p.get("per_page")).toBe("24");
  });

  it("builds storefront links, leaving out page 1", () => {
    expect(listingHref("/baby/", q, { page: 1 })).toBe("/baby/?brand=acme&size=0-3m&min=500&sort=newest");
    expect(listingHref("/baby/", parseListing({}, []))).toBe("/baby/");
  });
});

describe("pageWindow", () => {
  it("shows first, last and neighbours with gaps", () => {
    expect(pageWindow(1, 1)).toEqual([1]);
    expect(pageWindow(5, 10)).toEqual([1, null, 4, 5, 6, null, 10]);
    expect(pageWindow(2, 3)).toEqual([1, 2, 3]);
  });
});
