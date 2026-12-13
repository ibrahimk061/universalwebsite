/**
 * Link helpers. The API already validates links (SafeUrl), but the
 * storefront checks again before rendering an href (defence in depth).
 */

/** A safe href: site-relative path, https URL, mailto: or tel:. Anything else becomes null. */
export function safeHref(url: string | null | undefined): string | null {
  if (typeof url !== "string") {
    return null;
  }
  const value = url.trim();
  if (value === "") {
    return null;
  }
  if (value.startsWith("/")) {
    // "//host" and "/\host" are protocol-relative: treat as external, not allowed here.
    return value.startsWith("//") || value.startsWith("/\\") ? null : value;
  }
  if (/^(mailto|tel):/i.test(value)) {
    return /[\s<>"]/.test(value.replace(/^tel:/i, "").replace(/ /g, "")) ? null : value;
  }
  try {
    const parsed = new URL(value);
    return parsed.protocol === "https:" ? parsed.toString() : null;
  } catch {
    return null;
  }
}

/** True for links that should open with rel="noopener" (off-site). */
export function isExternal(href: string): boolean {
  return /^https:\/\//i.test(href);
}

/**
 * YouTube/Vimeo watch link → privacy-friendly embed URL, or null for
 * anything else (the admin only accepts these hosts).
 */
export function videoEmbedUrl(url: string): string | null {
  let parsed: URL;
  try {
    parsed = new URL(url);
  } catch {
    return null;
  }
  if (parsed.protocol !== "https:") {
    return null;
  }
  const host = parsed.hostname.toLowerCase();
  const id = /^[A-Za-z0-9_-]{6,20}$/;

  if (host === "youtu.be") {
    const v = parsed.pathname.slice(1);
    return id.test(v) ? `https://www.youtube-nocookie.com/embed/${v}` : null;
  }
  if (["www.youtube.com", "youtube.com", "www.youtube-nocookie.com"].includes(host)) {
    const v = parsed.searchParams.get("v") ?? parsed.pathname.match(/^\/(?:embed|shorts)\/([^/]+)/)?.[1] ?? "";
    return id.test(v) ? `https://www.youtube-nocookie.com/embed/${v}` : null;
  }
  if (host === "vimeo.com" || host === "player.vimeo.com") {
    const v = parsed.pathname.match(/(\d{6,12})/)?.[1];
    return v !== undefined ? `https://player.vimeo.com/video/${v}?dnt=1` : null;
  }
  return null;
}
