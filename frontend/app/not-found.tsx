import Link from "next/link";

export default function NotFound() {
  return (
    <div className="mx-auto max-w-xl px-4 py-24 text-center">
      <p className="font-display text-6xl font-extrabold text-primary">404</p>
      <h1 className="mt-4 font-display text-2xl font-bold">We couldn’t find that page</h1>
      <p className="mt-2 text-muted">It may have moved, or the link may be mistyped.</p>
      <div className="mt-8 flex flex-wrap justify-center gap-3">
        <Link href="/" className="btn">
          Go to the homepage
        </Link>
        <form action="/search/" method="get" role="search" className="flex gap-2">
          <label htmlFor="nf-search" className="sr-only">
            Search products
          </label>
          <input id="nf-search" name="q" type="search" minLength={2} placeholder="Search products" className="h-11 rounded-ctl border border-line bg-surface px-4" />
        </form>
      </div>
    </div>
  );
}
