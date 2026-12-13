"use client";

import { useRouter } from "next/navigation";
import { useEffect, useId, useRef, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import {
  clearRecentSearches,
  recentSearches,
} from "@/components/search/recent";
import { cleanTerm, isSearchable, SEARCH_MAX } from "@/lib/search";

type Option = {
  type: "category" | "product" | "recent";
  label: string;
  url: string;
};

const DEBOUNCE_MS = 250;

/**
 * Header search with suggestions as you type (ARIA combobox). Without
 * JavaScript it is a plain GET form to /search/. Suggestions come from
 * /api/search/suggest/; recent searches stay in this browser only.
 */
export function SearchBox() {
  const router = useRouter();
  const listId = useId();
  const inputRef = useRef<HTMLInputElement>(null);
  const [value, setValue] = useState("");
  const [suggestions, setSuggestions] = useState<{
    term: string;
    items: Option[];
  }>({ term: "", items: [] });
  const [recent, setRecent] = useState<string[]>([]);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);

  const term = cleanTerm(value);
  const showRecent = !isSearchable(term);
  const options: Option[] = showRecent
    ? recent.map((r) => ({
        type: "recent",
        label: r,
        url: `/search/?q=${encodeURIComponent(r)}`,
      }))
    : suggestions.term === term
      ? suggestions.items
      : [];
  const expanded = open && options.length > 0;

  useEffect(() => {
    if (!isSearchable(term)) return;
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      fetch(`/api/search/suggest/?q=${encodeURIComponent(term)}`, {
        signal: controller.signal,
      })
        .then((res) => (res.ok ? res.json() : { data: [] }))
        .then((body: { data?: Option[] }) =>
          setSuggestions({
            term,
            items: Array.isArray(body.data) ? body.data : [],
          }),
        )
        .catch(() => undefined);
    }, DEBOUNCE_MS);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [term]);

  function go(url: string) {
    setOpen(false);
    setActive(-1);
    inputRef.current?.blur();
    router.push(url);
  }

  function onKeyDown(event: React.KeyboardEvent<HTMLInputElement>) {
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      if (options.length === 0) return;
      event.preventDefault();
      setOpen(true);
      const step = event.key === "ArrowDown" ? 1 : -1;
      // Cycles through the options and back to the typed text (-1).
      setActive((i) => {
        const next = i + step;
        return next >= options.length
          ? -1
          : next < -1
            ? options.length - 1
            : next;
      });
    } else if (event.key === "Escape") {
      if (expanded) {
        event.preventDefault();
        setOpen(false);
        setActive(-1);
      }
    } else if (
      event.key === "Enter" &&
      expanded &&
      active >= 0 &&
      active < options.length
    ) {
      event.preventDefault();
      go(options[active].url);
    }
  }

  return (
    <form
      action="/search/"
      method="get"
      role="search"
      className="relative w-full max-w-xl"
      onSubmit={(event) => {
        event.preventDefault();
        if (isSearchable(term)) go(`/search/?q=${encodeURIComponent(term)}`);
      }}
    >
      <label htmlFor={`${listId}-input`} className="sr-only">
        Search products
      </label>
      <input
        ref={inputRef}
        id={`${listId}-input`}
        name="q"
        type="search"
        minLength={2}
        maxLength={SEARCH_MAX}
        autoComplete="off"
        placeholder="Search products"
        role="combobox"
        aria-autocomplete="list"
        aria-expanded={expanded}
        aria-controls={`${listId}-list`}
        aria-activedescendant={
          expanded && active >= 0 && active < options.length
            ? `${listId}-opt-${active}`
            : undefined
        }
        value={value}
        onChange={(e) => {
          setValue(e.target.value);
          setOpen(true);
          setActive(-1);
        }}
        onFocus={() => {
          setRecent(recentSearches());
          setOpen(true);
        }}
        onBlur={() => setOpen(false)}
        onKeyDown={onKeyDown}
        className="h-11 w-full rounded-ctl border border-line bg-surface pl-4 pr-11 text-base placeholder:text-muted"
      />
      <button
        type="submit"
        className="absolute right-1 top-1 rounded-ctl p-2 text-muted hover:text-primary"
      >
        <Icon name="search" />
        <span className="sr-only">Search</span>
      </button>
      <div
        className={`absolute inset-x-0 top-full z-40 mt-1 overflow-hidden rounded-crd bg-surface shadow-lg ring-1 ring-line ${expanded ? "" : "hidden"}`}
        // Keep focus in the input while choosing with the mouse.
        onMouseDown={(e) => e.preventDefault()}
      >
        {showRecent && expanded && (
          <div className="flex items-center justify-between px-4 pt-3 text-sm text-muted">
            <span>Recent searches</span>
            <button
              type="button"
              className="font-semibold text-primary hover:underline"
              onClick={() => {
                clearRecentSearches();
                setRecent([]);
              }}
            >
              Clear
            </button>
          </div>
        )}
        <ul
          id={`${listId}-list`}
          role="listbox"
          aria-label="Suggestions"
          className="py-2"
        >
          {options.map((option, i) => (
            <li
              key={`${option.type}-${option.url}`}
              id={`${listId}-opt-${i}`}
              role="option"
              aria-selected={i === active}
              onClick={() => go(option.url)}
              onMouseEnter={() => setActive(i)}
              className={`flex cursor-pointer items-center gap-3 px-4 py-2.5 ${i === active ? "bg-primary-soft" : ""}`}
            >
              <span className="min-w-0 flex-1 truncate">{option.label}</span>
              {option.type === "category" && (
                <span className="shrink-0 text-xs font-semibold uppercase tracking-wide text-muted">
                  Category
                </span>
              )}
            </li>
          ))}
        </ul>
      </div>
    </form>
  );
}
