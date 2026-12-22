import { describe, expect, it } from "vitest";
import { formatLike } from "./money";

const sample = { amount: 111000, currency: "BDT", formatted: "৳1,110" };

describe("formatLike", () => {
  it("matches the API money format", () => {
    expect(formatLike(147000, sample)).toBe("৳1,470");
    expect(formatLike(123456789, sample)).toBe("৳1,234,567.89");
    expect(formatLike(5, sample)).toBe("৳0.05");
    expect(formatLike(1000, { ...sample, formatted: "Tk 10" })).toBe("Tk 10");
  });
});
