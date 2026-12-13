/**
 * Serialises structured data for a <script type="application/ld+json">.
 * "<" is escaped so content can never close the script element.
 */
export function jsonLd(data: unknown): string {
  return JSON.stringify(data).replace(/</g, "\\u003c");
}
