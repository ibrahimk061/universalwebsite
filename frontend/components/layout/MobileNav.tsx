"use client";

import Link from "next/link";
import { useRef } from "react";
import { Icon } from "@/components/ui/Icon";
import type { MenuItem } from "@/lib/api/types";
import { safeHref } from "@/lib/url";

/**
 * Slide-in menu (phones, and all screens when the menu style is "drawer").
 * A native modal <dialog> gives focus trapping and Escape for free.
 */
export function MobileNav({ items, storeName, alwaysVisible }: { items: MenuItem[]; storeName: string; alwaysVisible: boolean }) {
  const dialogRef = useRef<HTMLDialogElement>(null);

  return (
    <>
      <button
        type="button"
        onClick={() => dialogRef.current?.showModal()}
        className={`rounded-ctl p-2 hover:bg-primary-soft ${alwaysVisible ? "" : "md:hidden"}`}
        aria-haspopup="dialog"
      >
        <Icon name="menu" className="size-6" />
        <span className="sr-only">Open menu</span>
      </button>
      <dialog
        ref={dialogRef}
        aria-label={`${storeName} menu`}
        className="hdr-reset m-0 h-dvh max-h-none w-[min(22rem,88vw)] max-w-none bg-surface p-0 text-foreground backdrop:bg-black/40"
        onClick={(event) => {
          // Close on a backdrop click or after choosing a link.
          const target = event.target as HTMLElement;
          if (target === dialogRef.current || target.closest("a") !== null) dialogRef.current?.close();
        }}
      >
        <div className="flex items-center justify-between border-b border-line px-4 py-3">
          <span className="font-display text-lg font-extrabold">{storeName}</span>
          <button
            type="button"
            onClick={() => dialogRef.current?.close()}
            className="rounded-ctl p-2 hover:bg-primary-soft"
          >
            <Icon name="close" className="size-6" />
            <span className="sr-only">Close menu</span>
          </button>
        </div>
        <nav aria-label="Menu" className="p-2">
          <MenuList items={items} depth={0} />
        </nav>
      </dialog>
    </>
  );
}

function MenuList({ items, depth }: { items: MenuItem[]; depth: number }) {
  return (
    <ul className={depth > 0 ? "ml-3 border-l border-line pl-2" : ""}>
      {items.map((item, i) =>
        item.children.length > 0 ? (
          <li key={`${item.label}-${i}`}>
            <details className="group">
              <summary className="flex cursor-pointer list-none items-center justify-between rounded-ctl px-3 py-3 font-semibold hover:bg-primary-soft">
                {item.label}
                <Icon name="chevron-down" className="size-4 transition-transform group-open:rotate-180" />
              </summary>
              <ul className="ml-3 border-l border-line pl-2">
                <li>
                  <ItemLink item={{ ...item, label: `All ${item.label}` }} />
                </li>
              </ul>
              <MenuList items={item.children} depth={depth + 1} />
            </details>
          </li>
        ) : (
          <li key={`${item.label}-${i}`}>
            <ItemLink item={item} />
          </li>
        ),
      )}
    </ul>
  );
}

function ItemLink({ item }: { item: MenuItem }) {
  const href = safeHref(item.url);
  const className = "block rounded-ctl px-3 py-3 hover:bg-primary-soft hover:text-primary";
  if (href === null) return <span className={className}>{item.label}</span>;
  const newTab = item.new_tab ? { target: "_blank", rel: "noopener noreferrer" } : {};
  return href.startsWith("/") ? (
    <Link href={href} prefetch={false} className={className} {...newTab}>
      {item.label}
    </Link>
  ) : (
    <a href={href} className={className} rel="noopener" {...newTab}>
      {item.label}
    </a>
  );
}
