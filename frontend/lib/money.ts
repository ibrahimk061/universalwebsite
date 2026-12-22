import type { Money } from "@/lib/api/types";

/**
 * Formats a paisa amount the way the API does (Money::format: store symbol,
 * thousands commas, fraction only when not whole), taking the symbol from a
 * Money the API sent. Display only: totals that matter are priced by the server.
 */
export function formatLike(paisa: number, sample: Money): string {
  const symbol = sample.formatted.replace(/[\d,]+(\.\d+)?$/, "");
  const whole = Math.trunc(paisa / 100).toLocaleString("en-US");
  const fraction = Math.abs(paisa % 100);
  return `${symbol}${whole}${fraction === 0 ? "" : `.${String(fraction).padStart(2, "0")}`}`;
}
