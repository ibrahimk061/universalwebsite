"use client";

import { useSyncExternalStore } from "react";
import { Icon } from "@/components/ui/Icon";
import { THEME_STORAGE_KEY } from "@/lib/theme";

/*
 * The "dark" class on <html> is the source of truth: the head script sets it
 * before paint, this button flips it and remembers the choice. Watching the
 * class (not React state) keeps every toggle on the page in step.
 */
function subscribe(onChange: () => void): () => void {
  const observer = new MutationObserver(onChange);
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });
  return () => observer.disconnect();
}

const isDark = () => document.documentElement.classList.contains("dark");

export function ThemeToggle() {
  // Server render and first paint can't know the visitor's choice: show the moon until mounted.
  const dark = useSyncExternalStore(subscribe, isDark, () => false);

  function toggle() {
    const next = !isDark();
    document.documentElement.classList.toggle("dark", next);
    try {
      localStorage.setItem(THEME_STORAGE_KEY, next ? "dark" : "light");
    } catch {
      // Private mode or storage blocked: the switch still works for this page.
    }
  }

  const label = dark ? "Switch to light mode" : "Switch to dark mode";
  return (
    <button
      type="button"
      onClick={toggle}
      aria-label={label}
      title={label}
      className="rounded-ctl p-2 hover:bg-primary-soft hover:text-primary"
    >
      <Icon name={dark ? "sun" : "moon"} className="size-6" />
    </button>
  );
}
