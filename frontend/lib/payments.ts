/**
 * The storefront only follows a payment page that is https (bKash, Nagad
 * live) or Nagad's http sandbox; anything else the API answers is ignored,
 * so a bad value can never send a shopper to a javascript: or other URL.
 */
export function safeGatewayUrl(url: string | null | undefined): string | null {
  if (!url) return null;
  let parsed: URL;
  try {
    parsed = new URL(url);
  } catch {
    return null;
  }
  if (parsed.protocol === "https:") return parsed.href;
  if (parsed.protocol === "http:" && parsed.hostname === "sandbox.mynagad.com") return parsed.href;
  return null;
}
