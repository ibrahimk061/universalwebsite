"use client";

import Script from "next/script";
import { usePathname, useSearchParams } from "next/navigation";
import { useEffect, useSyncExternalStore } from "react";
import type { TrackingConfig } from "@/lib/api/types";
import {
  consentServerSnapshot,
  consentSnapshot,
  gtag,
  isLoaded,
  markLoaded,
  reopenConsent,
  saveConsent,
  subscribeConsent,
  trackPageView,
  type Consent,
} from "@/lib/tracking/client";

const GTM = /^GTM-[A-Z0-9]{4,12}$/;
const GA4 = /^G-[A-Z0-9]{4,16}$/;
const PIXEL = /^[0-9]{8,20}$/;

const DENIED = { ad_storage: "denied", analytics_storage: "denied", ad_user_data: "denied", ad_personalization: "denied" };
const GRANTED = { ad_storage: "granted", analytics_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" };

/**
 * Cookie consent + tag loader (D-18: nothing loads until the shopper
 * accepts). GTM mode loads only GTM; otherwise GA4 and the Pixel load
 * directly. Google Consent Mode v2 is set to denied first, then granted.
 */
export function Tracking({ config }: { config: TrackingConfig }) {
  const ids = {
    gtm: config.gtm_id && GTM.test(config.gtm_id) ? config.gtm_id : null,
    ga4: config.ga4_id && GA4.test(config.ga4_id) ? config.ga4_id : null,
    pixel: config.pixel_id && PIXEL.test(config.pixel_id) ? config.pixel_id : null,
  };
  const enabled = ids.gtm !== null || ids.ga4 !== null || ids.pixel !== null;
  const consent = useSyncExternalStore(subscribeConsent, consentSnapshot, consentServerSnapshot);
  const granted = enabled && consent === "granted";
  const pathname = usePathname();
  const search = useSearchParams().toString();

  // Set the tools up once, after consent; then one page_view per route.
  useEffect(() => {
    if (!granted) return;
    if (!isLoaded()) {
      gtag("consent", "default", DENIED);
      gtag("consent", "update", GRANTED);
      if (ids.gtm) {
        window.dataLayer?.push({ "gtm.start": Date.now(), event: "gtm.js" });
      } else {
        if (ids.ga4) {
          window.gtag = gtag;
          gtag("js", new Date());
          gtag("config", ids.ga4, { send_page_view: false });
        }
        if (ids.pixel) {
          // Meta's queue stub, so calls made before fbevents.js arrives are kept.
          const queue: unknown[][] = [];
          const fbq = Object.assign((...args: unknown[]) => void queue.push(args), { queue, loaded: true, version: "2.0", push: undefined as unknown });
          fbq.push = fbq;
          window.fbq = fbq;
          (window as Window & { _fbq?: unknown })._fbq = fbq;
          fbq("init", ids.pixel);
        }
      }
      markLoaded({ ga4: !ids.gtm && ids.ga4 !== null, pixel: !ids.gtm && ids.pixel !== null });
    }
    trackPageView();
  }, [granted, pathname, search, ids.gtm, ids.ga4, ids.pixel]);

  if (!enabled) return null;

  const choose = (value: Consent) => {
    const wasLoaded = isLoaded();
    saveConsent(value);
    if (value === "denied" && wasLoaded) {
      // Scripts already on the page can't be unloaded: tell Google, then start clean.
      gtag("consent", "update", DENIED);
      window.location.reload();
    }
  };

  return (
    <>
      {granted && ids.gtm && <Script id="gtm" src={`https://www.googletagmanager.com/gtm.js?id=${ids.gtm}`} strategy="afterInteractive" />}
      {granted && !ids.gtm && ids.ga4 && <Script id="ga4" src={`https://www.googletagmanager.com/gtag/js?id=${ids.ga4}`} strategy="afterInteractive" />}
      {granted && !ids.gtm && ids.pixel && <Script id="fb-pixel" src="https://connect.facebook.net/en_US/fbevents.js" strategy="afterInteractive" />}
      {consent === "ask" && (
        <section
          aria-label="Cookie choices"
          className="fixed inset-x-3 bottom-3 z-50 mx-auto max-w-2xl rounded-crd bg-surface p-4 shadow-lg ring-1 ring-line sm:p-5"
        >
          <p className="text-sm">
            We use cookies to understand how the shop is used and to show you relevant ads. The shop works the same if you decline.
          </p>
          <div className="mt-3 flex flex-wrap justify-end gap-2">
            <button type="button" onClick={() => choose("denied")} className="min-h-11 rounded-ctl px-4 font-semibold ring-1 ring-line hover:ring-primary">
              Decline
            </button>
            <button type="button" onClick={() => choose("granted")} className="btn min-h-11">
              Accept
            </button>
          </div>
        </section>
      )}
    </>
  );
}

/** Footer link that reopens the cookie choices. */
export function CookieSettingsButton() {
  return (
    <button type="button" onClick={reopenConsent} className="text-muted hover:text-primary hover:underline">
      Cookie settings
    </button>
  );
}
