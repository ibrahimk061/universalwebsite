import type { Metadata } from "next";
import { Sections } from "@/components/sections/Sections";
import { getAppearance, getHomeSections } from "@/lib/appearance";
import { jsonLd } from "@/lib/json-ld";
import { readServerEnv } from "@/lib/env";

export async function generateMetadata(): Promise<Metadata> {
  const appearance = await getAppearance();
  const storeName = appearance?.store.name ?? readServerEnv().storeName;
  // The layout template adds the store name to other pages; the homepage is its own title (staff-written, else the store name).
  const title = appearance?.design.home_seo?.title || storeName;
  const description = appearance?.design.home_seo?.description || undefined;
  return {
    title: { absolute: title },
    description,
    alternates: { canonical: "/" },
    openGraph: { title, description, url: "/" },
  };
}

export default async function HomePage() {
  const [appearance, sections] = await Promise.all([getAppearance(), getHomeSections()]);
  const storeName = appearance?.store.name ?? readServerEnv().storeName;
  const { siteUrl } = readServerEnv();

  return (
    <>
      <h1 className="sr-only">{storeName}</h1>
      {sections.length > 0 ? (
        <Sections sections={sections} cardStyle={appearance?.design.product_card_style ?? "soft"} />
      ) : (
        <div className="mx-auto max-w-3xl px-4 py-24 text-center">
          <p className="font-display text-3xl font-extrabold text-primary">{storeName}</p>
          <p className="mt-3 text-muted">Our shop is getting ready. Please check back soon.</p>
        </div>
      )}
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{
          __html: jsonLd({ "@context": "https://schema.org", "@type": "WebSite", name: storeName, url: `${siteUrl}/` }),
        }}
      />
    </>
  );
}
