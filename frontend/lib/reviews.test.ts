import { describe, expect, it } from "vitest";
import { ratingSchema, reviewProblems, starFills } from "@/lib/reviews";

describe("starFills", () => {
  it("fills whole and partial stars and clamps out-of-range values", () => {
    expect(starFills(4.3).map((n) => Math.round(n * 10) / 10)).toEqual([1, 1, 1, 1, 0.3]);
    expect(starFills(0)).toEqual([0, 0, 0, 0, 0]);
    expect(starFills(9)).toEqual([1, 1, 1, 1, 1]);
  });
});

describe("reviewProblems", () => {
  it("mirrors the server's rules", () => {
    expect(reviewProblems({ rating: 5, title: "", body: "Soft and fits well." })).toEqual({});
    expect(reviewProblems({ rating: 0, title: "x".repeat(101), body: "short" })).toEqual({
      rating: "Choose from 1 to 5 stars.",
      title: "Keep the title to 100 characters or fewer.",
      body: "Write at least 10 characters.",
    });
    expect(reviewProblems({ rating: 3, title: "", body: "x".repeat(2001) }).body).toMatch(/2000/);
  });
});

describe("ratingSchema", () => {
  it("emits nothing without genuine reviews", () => {
    expect(ratingSchema(null, [])).toEqual({});
    expect(ratingSchema({ average: 0, count: 0 }, [])).toEqual({});
  });

  it("describes the approved reviews", () => {
    const schema = ratingSchema({ average: 4.5, count: 2 }, [
      { id: 1, author: "Rina K.", verified_buyer: true, rating: 5, title: null, body: "Lovely and soft.", created_at: "2026-12-20T08:00:00Z" },
    ]);
    expect(schema.aggregateRating).toMatchObject({ ratingValue: 4.5, reviewCount: 2 });
    expect(schema.review?.[0]).toMatchObject({ author: { name: "Rina K." }, datePublished: "2026-12-20", reviewRating: { ratingValue: 5 } });
  });
});
