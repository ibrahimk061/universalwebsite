"use client";

import { useEffect, type MouseEvent, type ReactNode } from "react";
import type { ProductCard } from "@/lib/api/types";
import { track } from "@/lib/tracking/client";
import { listParams, productItem } from "@/lib/tracking/events";

/**
 * view_item_list for a rendered product list, and select_item when one of
 * its product links is clicked. Wraps server-rendered cards without
 * turning them into client components.
 */
export function ListTracker({ listName, products, children }: { listName: string; products: ProductCard[]; children: ReactNode }) {
  const currency = products[0]?.price.min.currency ?? "";
  const key = products.map((p) => p.id).join(",");

  useEffect(() => {
    if (products.length > 0) track("view_item_list", listParams(currency, listName, products));
    // `key` stands for the products shown: a new page or filter gives a new list.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [listName, key]);

  const onClick = (e: MouseEvent<HTMLDivElement>) => {
    const link = (e.target as HTMLElement).closest("a[href]");
    if (!link) return;
    const path = new URL(link.getAttribute("href") ?? "", window.location.href).pathname;
    const index = products.findIndex((p) => new URL(p.url, window.location.href).pathname === path);
    if (index < 0) return;
    const item = productItem(products[index], { item_list_name: listName, index });
    track("select_item", { currency, item_list_name: listName, items: [item] });
  };

  return (
    // Click tracking only; the links inside stay the real, keyboard-usable controls.
    <div onClickCapture={onClick}>{children}</div>
  );
}
