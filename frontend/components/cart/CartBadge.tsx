"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import type { Cart } from "@/lib/api/types";
import { CART_EVENT, call, itemCount } from "@/lib/cart-client";

/** Header cart link with the item count, loaded in the browser so every page stays static. */
export function CartBadge() {
  const [count, setCount] = useState<number | null>(null);

  useEffect(() => {
    let alive = true;
    call<Cart>("/api/cart/").then((r) => alive && r.ok && setCount(itemCount(r.data.items)));
    const onChange = (e: Event) => setCount((e as CustomEvent<number>).detail);
    window.addEventListener(CART_EVENT, onChange);
    return () => {
      alive = false;
      window.removeEventListener(CART_EVENT, onChange);
    };
  }, []);

  return (
    <Link href="/cart/" prefetch={false} className="relative rounded-ctl p-2 hover:bg-primary-soft hover:text-primary">
      <Icon name="bag" className="size-6" />
      {count !== null && count > 0 && (
        <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 flex min-w-5 items-center justify-center rounded-full bg-primary px-1 text-xs font-bold text-on-primary">
          {count > 99 ? "99+" : count}
        </span>
      )}
      <span className="sr-only">{count ? `Cart, ${count} ${count === 1 ? "item" : "items"}` : "Cart"}</span>
    </Link>
  );
}
