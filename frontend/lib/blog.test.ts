import { describe, expect, it } from "vitest";
import type { BlogPost } from "@/lib/api/types";
import { articleSchema, blogDate, blogPageNumber, blogPageUrl } from "@/lib/blog";

const post: BlogPost = {
  id: 1,
  title: "Newborn checklist",
  slug: "newborn-checklist",
  url: "/blog/newborn-checklist/",
  excerpt: "What to buy",
  author_name: null,
  image: { url: "https://api.example/storage/a.jpg", alt: "Baby clothes", width: 800, height: 600 },
  published_at: "2026-12-24T20:00:00+00:00",
  updated_at: "2026-12-25T02:00:00+00:00",
  body_html: "<p>Text</p>",
  reading_minutes: 1,
  seo: { title: "Newborn checklist", description: "What to buy", canonical: "", robots: "index,follow", og_title: null, og_description: null },
  faqs: [],
};

describe("blog helpers", () => {
  it("formats dates in Bangladesh time", () => {
    expect(blogDate("2026-12-24T20:00:00+00:00")).toBe("25 December 2026");
    expect(blogDate("nope")).toBeNull();
    expect(blogDate(null)).toBeNull();
  });

  it("accepts only list pages from 2 up", () => {
    expect(blogPageNumber("2")).toBe(2);
    expect(blogPageNumber("1")).toBeNull();
    expect(blogPageNumber("02")).toBeNull();
    expect(blogPageNumber("abc")).toBeNull();
    expect(blogPageUrl(1)).toBe("/blog/");
    expect(blogPageUrl(3)).toBe("/blog/page/3/");
  });

  it("builds Article data from what the store entered", () => {
    const schema = articleSchema(post, "https://shop.example", "BUBELLE");
    expect(schema["@type"]).toBe("Article");
    expect(schema.mainEntityOfPage).toBe("https://shop.example/blog/newborn-checklist/");
    expect(schema.author).toEqual({ "@type": "Organization", name: "BUBELLE", url: "https://shop.example/" });
    expect(schema.image).toEqual(["https://api.example/storage/a.jpg"]);
    expect(articleSchema({ ...post, author_name: "Store team" }, "https://shop.example", "BUBELLE").author).toEqual({
      "@type": "Person",
      name: "Store team",
    });
  });
});
