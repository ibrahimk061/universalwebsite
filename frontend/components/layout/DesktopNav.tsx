"use client";

import Link from "next/link";
import { useEffect, useId, useRef, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import type { MenuItem } from "@/lib/api/types";
import { safeHref } from "@/lib/url";

/**
 * Primary navigation for wide screens (Appearance → Menus → Primary).
 * "mega" opens a full-width panel with columns; "dropdown" a small list.
 * Opens on hover or with the arrow button; Escape and clicking elsewhere close it.
 */
export function DesktopNav({
  items,
  style,
  label,
  inline = false,
}: {
  items: MenuItem[];
  style: "mega" | "dropdown";
  label: string;
  /** In the logo row: mega panels then span the whole row (positioned from the row, not the nav). */
  inline?: boolean;
}) {
  const [open, setOpen] = useState<number | null>(null);
  const navRef = useRef<HTMLElement>(null);
  const baseId = useId();

  useEffect(() => {
    if (open === null) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        navRef.current?.querySelector<HTMLButtonElement>(`[data-index="${open}"]`)?.focus();
        setOpen(null);
      }
    };
    const onClick = (event: MouseEvent) => {
      if (!navRef.current?.contains(event.target as Node)) setOpen(null);
    };
    document.addEventListener("keydown", onKey);
    document.addEventListener("click", onClick);
    return () => {
      document.removeEventListener("keydown", onKey);
      document.removeEventListener("click", onClick);
    };
  }, [open]);

  return (
    <nav ref={navRef} aria-label={label} className={`${inline ? "" : "relative"} hidden md:block`}>
      <ul className="flex flex-wrap items-center justify-center gap-1">
        {items.map((item, index) => {
          const hasChildren = item.children.length > 0;
          const panelId = `${baseId}-${index}`;
          const isOpen = open === index;
          return (
            <li
              key={`${item.label}-${index}`}
              className={style === "dropdown" ? "relative" : undefined}
              onMouseEnter={() => hasChildren && setOpen(index)}
              onMouseLeave={() => hasChildren && setOpen((current) => (current === index ? null : current))}
            >
              <span className="flex items-center">
                <NavLink item={item} className="rounded-ctl px-3 py-2 font-semibold hover:text-primary" />
                {hasChildren && (
                  <button
                    type="button"
                    data-index={index}
                    aria-expanded={isOpen}
                    aria-controls={panelId}
                    onClick={() => setOpen(isOpen ? null : index)}
                    className="-ml-2 rounded-ctl p-1 hover:text-primary"
                  >
                    <span className="sr-only">Show {item.label} menu</span>
                    <Icon name="chevron-down" className={`size-4 transition-transform ${isOpen ? "rotate-180" : ""}`} />
                  </button>
                )}
              </span>
              {hasChildren && (
                <div
                  id={panelId}
                  hidden={!isOpen}
                  className={
                    style === "mega"
                      ? "hdr-reset absolute inset-x-0 top-full z-40 rounded-b-crd border border-line bg-surface p-6 shadow-lg"
                      : "hdr-reset absolute left-0 top-full z-40 min-w-56 rounded-crd border border-line bg-surface p-3 shadow-lg"
                  }
                >
                  {style === "mega" ? <MegaPanel item={item} /> : <DropdownList items={item.children} />}
                </div>
              )}
            </li>
          );
        })}
      </ul>
    </nav>
  );
}

function MegaPanel({ item }: { item: MenuItem }) {
  return (
    <div className="mx-auto grid max-w-6xl grid-cols-2 gap-6 lg:grid-cols-4">
      {item.children.map((child, i) => (
        <div key={`${child.label}-${i}`}>
          <NavLink item={child} className="font-bold text-primary hover:underline" />
          {child.children.length > 0 && (
            <ul className="mt-2 space-y-1.5">
              {child.children.map((leaf, j) => (
                <li key={`${leaf.label}-${j}`}>
                  <NavLink item={leaf} className="text-sm text-muted hover:text-primary" />
                </li>
              ))}
            </ul>
          )}
        </div>
      ))}
      <div className="col-span-full border-t border-line pt-3">
        <NavLink item={{ ...item, label: `See all ${item.label}` }} className="text-sm font-semibold text-secondary hover:underline" />
      </div>
    </div>
  );
}

function DropdownList({ items }: { items: MenuItem[] }) {
  return (
    <ul className="space-y-1">
      {items.map((child, i) => (
        <li key={`${child.label}-${i}`}>
          <NavLink item={child} className="block rounded-ctl px-3 py-1.5 font-medium hover:bg-primary-soft hover:text-primary" />
          {child.children.length > 0 && (
            <ul className="ml-3 border-l border-line pl-2">
              {child.children.map((leaf, j) => (
                <li key={`${leaf.label}-${j}`}>
                  <NavLink item={leaf} className="block rounded-ctl px-3 py-1 text-sm text-muted hover:text-primary" />
                </li>
              ))}
            </ul>
          )}
        </li>
      ))}
    </ul>
  );
}

function NavLink({ item, className }: { item: MenuItem; className: string }) {
  const href = safeHref(item.url);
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
