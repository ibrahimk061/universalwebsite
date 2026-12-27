import type { Metadata } from "next";
import { Suspense } from "react";
import { Footer } from "@/components/layout/Footer";
import { Header } from "@/components/layout/Header";
import { PopupBanners } from "@/components/layout/PopupBanner";
import { PreviewBar } from "@/components/layout/PreviewBar";
import { TopBar } from "@/components/layout/TopBar";
import { Tracking } from "@/components/tracking/Tracking";
import { getAppearance } from "@/lib/appearance";
import { readServerEnv } from "@/lib/env";
import { fontVariables } from "@/lib/fonts";
import { darkModeOf, safeStyleText, themeCss, themeInitScript } from "@/lib/theme";
import "./globals.css";

// Search-engine verification tags staff can enter (Appearance → Customise).
const VERIFICATION_NAMES: Record<string, string> = {
  google: "google-site-verification",
  bing: "msvalidate.01",
  facebook: "facebook-domain-verification",
  pinterest: "p:domain_verify",
  yandex: "yandex-verification",
};

export async function generateMetadata(): Promise<Metadata> {
  const env = readServerEnv();
  const appearance = await getAppearance();
  const storeName = appearance?.store.name ?? env.storeName;
  const verification = Object.fromEntries(
    Object.entries(appearance?.verification ?? {})
      .filter(([key, value]) => key in VERIFICATION_NAMES && typeof value === "string" && /^[\w.:-]{1,200}$/.test(value))
      .map(([key, value]) => [VERIFICATION_NAMES[key], value as string]),
  );

  return {
    metadataBase: new URL(env.siteUrl),
    title: { default: storeName, template: `%s | ${storeName}` },
    applicationName: storeName,
    openGraph: { siteName: storeName, type: "website", locale: "en_BD" },
    robots: env.siteIndexable && !appearance?.preview ? { index: true, follow: true } : { index: false, follow: false },
    icons: appearance?.design.favicon ? { icon: appearance.design.favicon.url } : undefined,
    other: verification,
  };
}

export default async function RootLayout({ children }: LayoutProps<"/">) {
  const env = readServerEnv();
  const appearance = await getAppearance();
  const storeName = appearance?.store.name ?? env.storeName;
  const banners = appearance?.banners ?? [];
  const themeInit = themeInitScript(darkModeOf(appearance?.design));

  return (
    <html
      lang="en"
      className={`${fontVariables} h-full antialiased`}
      data-theme={appearance?.theme ?? "baby"}
      data-button={appearance?.design.button_style ?? "solid"}
      // The head script may add "dark" before React hydrates.
      suppressHydrationWarning
    >
      <head>
        {themeInit && <script dangerouslySetInnerHTML={{ __html: themeInit }} />}
        <style id="theme-tokens">{themeCss(appearance?.design ?? null)}</style>
        {appearance?.custom_css ? <style id="custom-css">{safeStyleText(appearance.custom_css)}</style> : null}
      </head>
      <body className="flex min-h-full flex-col">
        <a
          href="#main"
          className="sr-only z-50 rounded-ctl bg-surface px-4 py-2 font-semibold focus:not-sr-only focus:fixed focus:left-2 focus:top-2"
        >
          Skip to content
        </a>
        {appearance?.preview && <PreviewBar />}
        <TopBar menu={appearance?.menus.top_bar} banners={banners.filter((b) => b.kind === "top_bar")} />
        <Header appearance={appearance} storeName={storeName} />
        <main id="main" className="flex-1">
          {children}
        </main>
        <Footer appearance={appearance} storeName={storeName} />
        {/* Reads the URL in the browser: its own boundary keeps every page's shell static. */}
        <Suspense fallback={null}>
          <PopupBanners banners={banners.filter((b) => b.kind === "popup")} />
        </Suspense>
        {appearance?.tracking && !appearance.preview && (
          <Suspense fallback={null}>
            <Tracking config={appearance.tracking} />
          </Suspense>
        )}
      </body>
    </html>
  );
}
