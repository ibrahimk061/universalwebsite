import { PIXEL_EVENTS, pixelParams, type EcommerceParams } from "@/lib/tracking/events";

/**
 * Browser side of tracking (docs/TRACKING.md). Events always go to the
 * dataLayer (an in-page array: nothing leaves the browser until the shopper
 * accepts and a tag script loads). Direct GA4 / Pixel calls are made only
 * when those scripts were loaded after consent. Failures never throw.
 */
type Fn = (...args: unknown[]) => void;
declare global {
  interface Window {
    dataLayer?: unknown[];
    gtag?: Fn;
    fbq?: Fn;
  }
}

export const CONSENT_KEY = "tracking-consent";
const CHANGED = "tracking:consent-changed";
export type Consent = "granted" | "denied";
/** "unknown" on the server and before hydration; "ask" shows the banner. */
export type ConsentView = Consent | "ask" | "unknown";

const state = { direct: { ga4: false, pixel: false }, granted: false, reopened: false, memory: null as Consent | null };

function readConsent(): Consent | null {
  try {
    const v = window.localStorage.getItem(CONSENT_KEY);
    return v === "granted" || v === "denied" ? v : null;
  } catch {
    return state.memory;
  }
}

/** useSyncExternalStore snapshot: the shopper's saved choice. */
export function consentSnapshot(): ConsentView {
  if (state.reopened) return "ask";
  return readConsent() ?? "ask";
}

export function consentServerSnapshot(): ConsentView {
  return "unknown";
}

export function subscribeConsent(onChange: () => void): () => void {
  window.addEventListener(CHANGED, onChange);
  window.addEventListener("storage", onChange);
  return () => {
    window.removeEventListener(CHANGED, onChange);
    window.removeEventListener("storage", onChange);
  };
}

export function saveConsent(value: Consent): void {
  state.memory = value;
  state.reopened = false;
  try {
    window.localStorage.setItem(CONSENT_KEY, value);
  } catch {
    // Private mode: the choice lasts for this page only.
  }
  window.dispatchEvent(new Event(CHANGED));
}

/** "Cookie settings" in the footer: show the banner again. */
export function reopenConsent(): void {
  state.reopened = true;
  window.dispatchEvent(new Event(CHANGED));
}

/** True once the loader has set up the tools (once per page load). */
export function isLoaded(): boolean {
  return state.granted;
}

/** Called by the loader after consent, when the enabled tools are set up. */
export function markLoaded(direct: { ga4: boolean; pixel: boolean }): void {
  state.direct = direct;
  state.granted = true;
  // Events from before the choice (already in the dataLayer for GTM) go to direct tools now.
  pending.splice(0).forEach(([event, params]) => sendDirect(event, params));
}

type Params = EcommerceParams | { search_term: string };
const pending: [string, Params][] = [];

function sendDirect(event: string, params: Params): void {
  if (!state.granted) {
    if (pending.length < 50) pending.push([event, params]);
    return;
  }
  if (state.direct.ga4) gtag("event", event, params);
  const pixelEvent = PIXEL_EVENTS[event];
  if (state.direct.pixel && pixelEvent && window.fbq) {
    const eventId = "transaction_id" in params ? params.transaction_id : undefined;
    window.fbq("track", pixelEvent, pixelParams(params), eventId ? { eventID: eventId } : undefined);
  }
}

function dataLayer(): unknown[] {
  window.dataLayer = window.dataLayer ?? [];
  return window.dataLayer;
}

/** gtag() as Google defines it: it must push the `arguments` object, not an array. */
// eslint-disable-next-line @typescript-eslint/no-unused-vars
export function gtag(..._args: unknown[]): void {
  // eslint-disable-next-line prefer-rest-params
  dataLayer().push(arguments);
}

export function track(event: string, params: Params): void {
  try {
    const layer = dataLayer();
    if ("search_term" in params) {
      layer.push({ event, search_term: params.search_term });
    } else {
      layer.push({ ecommerce: null });
      layer.push({ event, ecommerce: params });
    }
    sendDirect(event, params);
  } catch {
    // Tracking must never break the shop.
  }
}

export function trackPageView(): void {
  try {
    const page = { page_location: window.location.href, page_title: document.title };
    dataLayer().push({ event: "page_view", ...page });
    if (state.direct.ga4) gtag("event", "page_view", page);
    if (state.direct.pixel && window.fbq) window.fbq("track", "PageView");
  } catch {
    // ignore
  }
}
