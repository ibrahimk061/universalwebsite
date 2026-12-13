import { readServerEnv } from "@/lib/env";

// Placeholder until the theme engine and storefront pages land (roadmap P1-8, P1-9).
export default function Home() {
  const { storeName } = readServerEnv();
  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col items-center justify-center gap-4 px-6 py-24 text-center">
      <h1 className="text-3xl font-semibold tracking-tight">{storeName}</h1>
      <p className="text-base text-foreground/70">Our store is being prepared. Please check back soon.</p>
    </main>
  );
}
