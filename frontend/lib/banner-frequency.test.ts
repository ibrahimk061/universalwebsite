import { describe, expect, it } from "vitest";
import { shouldShowBanner } from "./banner-frequency";

const never = { session: false, lastSeenAt: null };
// 2026-12-13 10:00 Dhaka = 04:00 UTC
const now = Date.UTC(2026, 11, 13, 4, 0);

describe("shouldShowBanner", () => {
  it("shows every_visit banners always", () => {
    expect(shouldShowBanner("every_visit", { session: true, lastSeenAt: now }, now)).toBe(true);
  });

  it("shows once per session", () => {
    expect(shouldShowBanner("once_per_session", never, now)).toBe(true);
    expect(shouldShowBanner("once_per_session", { session: true, lastSeenAt: now }, now)).toBe(false);
  });

  it("shows once ever", () => {
    expect(shouldShowBanner("once", never, now)).toBe(true);
    expect(shouldShowBanner("once", { session: false, lastSeenAt: now - 90 * 86_400_000 }, now)).toBe(false);
  });

  it("shows once per Bangladesh calendar day", () => {
    // Seen at 23:30 Dhaka the day before (17:30 UTC on the 12th): new day now.
    expect(shouldShowBanner("once_per_day", { session: false, lastSeenAt: Date.UTC(2026, 11, 12, 17, 30) }, now)).toBe(true);
    // Seen at 00:30 Dhaka today (18:30 UTC on the 12th): same Dhaka day.
    expect(shouldShowBanner("once_per_day", { session: false, lastSeenAt: Date.UTC(2026, 11, 12, 18, 30) }, now)).toBe(false);
    expect(shouldShowBanner("once_per_day", never, now)).toBe(true);
  });
});
