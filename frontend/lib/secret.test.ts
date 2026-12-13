import { describe, expect, it, vi } from "vitest";

vi.mock("server-only", () => ({}));

import { secretMatches } from "./secret";

describe("secretMatches", () => {
  const secret = "s".repeat(40);

  it("accepts only the exact secret", () => {
    expect(secretMatches(secret, secret)).toBe(true);
    expect(secretMatches(secret + "x", secret)).toBe(false);
    expect(secretMatches("", secret)).toBe(false);
  });

  it("refuses everything when no secret is configured", () => {
    expect(secretMatches("", "")).toBe(false);
    expect(secretMatches(null, null)).toBe(false);
    expect(secretMatches("anything", null)).toBe(false);
  });
});
