import type { Metadata } from "next";
import { readServerEnv } from "@/lib/env";
import "./globals.css";

export function generateMetadata(): Metadata {
  const { storeName, siteIndexable } = readServerEnv();
  return {
    title: { default: storeName, template: `%s | ${storeName}` },
    robots: siteIndexable ? { index: true, follow: true } : { index: false, follow: false },
  };
}

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="en" className="h-full antialiased">
      <body className="flex min-h-full flex-col">{children}</body>
    </html>
  );
}
