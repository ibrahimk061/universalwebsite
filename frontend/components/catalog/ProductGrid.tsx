import { ProductCard } from "@/components/product/ProductCard";
import { ListTracker } from "@/components/tracking/ListTracker";
import type { ProductCard as Card } from "@/lib/api/types";

/** listName: report the list for analytics (view_item_list / select_item). */
export function ProductGrid({ products, cardStyle, listName }: { products: Card[]; cardStyle: string; listName?: string }) {
  if (products.length === 0) {
    return (
      <div className="rounded-crd bg-surface p-10 text-center ring-1 ring-line">
        <p className="font-semibold">No products match these filters.</p>
        <p className="mt-1 text-sm text-muted">Try removing a filter.</p>
      </div>
    );
  }
  const grid = (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-5 xl:grid-cols-4">
      {products.map((p, i) => (
        <li key={p.id}>
          <ProductCard product={p} variant={cardStyle} priority={i < 2} />
        </li>
      ))}
    </ul>
  );
  return listName ? (
    <ListTracker listName={listName} products={products}>
      {grid}
    </ListTracker>
  ) : (
    grid
  );
}
