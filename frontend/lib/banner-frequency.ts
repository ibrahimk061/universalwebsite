import type { BannerFrequency } from "@/lib/api/types";

/**
 * How often a visitor sees a popup banner (Appearance → Banners). Pure so it
 * can be tested; the component passes in what it last stored for the banner.
 *
 * - every_visit: on every page load
 * - once_per_session: once until the browser session ends (sessionStorage)
 * - once_per_day: once per calendar day in Bangladesh time
 * - once: never again after it was seen (localStorage)
 */
export function shouldShowBanner(
  frequency: BannerFrequency,
  seen: { session: boolean; lastSeenAt: number | null },
  now: number,
): boolean {
  switch (frequency) {
    case "every_visit":
      return true;
    case "once_per_session":
      return !seen.session;
    case "once":
      return seen.lastSeenAt === null;
    case "once_per_day":
      return seen.lastSeenAt === null || dhakaDay(seen.lastSeenAt) !== dhakaDay(now);
    default:
      return false;
  }
}

/** Calendar day in Asia/Dhaka (UTC+6, no daylight saving). */
function dhakaDay(epochMs: number): string {
  return new Date(epochMs + 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
}
