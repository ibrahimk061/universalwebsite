import { describe, expect, it } from "vitest";
import { passwordProblem, safeNext } from "./account-client";

describe("safeNext", () => {
  it("keeps same-site paths only", () => {
    expect(safeNext("/checkout/")).toBe("/checkout/");
    expect(safeNext(null)).toBe("/account/");
    expect(safeNext("//evil.example/")).toBe("/account/");
    expect(safeNext("https://evil.example/")).toBe("/account/");
    expect(safeNext("/\\evil.example")).toBe("/account/");
  });
});

describe("passwordProblem", () => {
  it("needs 8+ characters with letters and numbers", () => {
    expect(passwordProblem("abc12")).toMatch(/8/);
    expect(passwordProblem("abcdefgh")).toMatch(/letters and numbers/);
    expect(passwordProblem("abcd1234")).toBeNull();
  });
});
