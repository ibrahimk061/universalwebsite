import { describe, expect, it } from "vitest";
import { timeLeft } from "./countdown";

describe("timeLeft", () => {
  const end = Date.parse("2026-12-23T12:00:00Z");

  it("shows days only when at least one day is left", () => {
    expect(timeLeft(end, Date.parse("2026-12-21T09:58:57Z"))).toBe("2d 02:01:03");
    expect(timeLeft(end, Date.parse("2026-12-23T11:00:00Z"))).toBe("01:00:00");
  });

  it("returns null at or after the end", () => {
    expect(timeLeft(end, end)).toBeNull();
    expect(timeLeft(end, end + 5000)).toBeNull();
  });
});
