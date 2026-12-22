import { describe, expect, it } from "vitest";
import { decimalPrice, pageMetadata } from "./seo";

const seo = { title: "Rompers", description: "Soft rompers", canonical: "x", robots: "index,follow", og_title: null, og_description: null };

describe("pageMetadata", () => {
  it("indexes only when the site is live and staff allow it", () => {
    expect(pageMetadata(seo, { siteIndexable: true, siteUrl: "https://s.example", path: "/baby/" }).robots).toEqual({ index: true, follow: true });
    expect(pageMetadata(seo, { siteIndexable: false, siteUrl: "https://s.example", path: "/baby/" }).robots).toEqual({ index: false, follow: false });
    expect(
      pageMetadata({ ...seo, robots: "noindex,follow" }, { siteIndexable: true, siteUrl: "https://s.example", path: "/baby/" }).robots,
    ).toEqual({ index: false, follow: true });
  });

  it("uses the clean storefront URL as canonical", () => {
    const meta = pageMetadata(seo, { siteIndexable: true, siteUrl: "https://s.example", path: "/baby/clothing/" });
    expect(meta.alternates?.canonical).toBe("https://s.example/baby/clothing/");
  });

  it("uses a staff canonical for products only when it is an http(s) URL, and passes keywords", () => {
    const custom = { ...seo, canonical: "https://s.example/main-romper/", keywords: ["romper"] };
    const opts = { siteIndexable: true, siteUrl: "https://s.example", path: "/romper/" };
    expect(pageMetadata(custom, { ...opts, customCanonical: true }).alternates?.canonical).toBe("https://s.example/main-romper/");
    expect(pageMetadata(custom, opts).alternates?.canonical).toBe("https://s.example/romper/");
    expect(pageMetadata({ ...custom, canonical: "javascript:alert(1)" }, { ...opts, customCanonical: true }).alternates?.canonical).toBe("https://s.example/romper/");
    expect(pageMetadata(custom, opts).keywords).toEqual(["romper"]);
  });
});

describe("decimalPrice", () => {
  it("formats paisa as a decimal", () => {
    expect(decimalPrice(129900)).toBe("1299.00");
    expect(decimalPrice(5)).toBe("0.05");
  });
});
