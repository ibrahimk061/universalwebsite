import "server-only";
import { createHash, timingSafeEqual } from "node:crypto";

/** Constant-time comparison of a presented secret with the expected one (hashing hides the length). */
export function secretMatches(presented: string | null, expected: string | null): boolean {
  if (presented === null || expected === null || expected === "") {
    return false;
  }
  const a = createHash("sha256").update(presented).digest();
  const b = createHash("sha256").update(expected).digest();
  return timingSafeEqual(a, b);
}
