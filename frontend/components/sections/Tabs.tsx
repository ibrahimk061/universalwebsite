"use client";

import { useRef, useState, type KeyboardEvent, type ReactNode } from "react";

/**
 * WAI-ARIA tabs. Every panel is server-rendered and stays in the HTML
 * (inactive ones are `hidden`), so crawlers see all of them and switching
 * needs no extra request.
 */
export function Tabs({
  id,
  labels,
  panels,
  look = "pills",
}: {
  id: string;
  labels: string[];
  panels: ReactNode[];
  /** pills: separate coloured buttons; segmented: one soft bar with the active tab raised in white. */
  look?: "pills" | "segmented";
}) {
  const [active, setActive] = useState(0);
  const tabs = useRef<(HTMLButtonElement | null)[]>([]);

  const select = (index: number) => {
    const next = (index + labels.length) % labels.length;
    setActive(next);
    tabs.current[next]?.focus();
  };

  const onKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
    const moves: Record<string, number> = { ArrowRight: active + 1, ArrowLeft: active - 1, Home: 0, End: labels.length - 1 };
    if (event.key in moves) {
      event.preventDefault();
      select(moves[event.key]);
    }
  };

  return (
    <div>
      <div
        role="tablist"
        className={`scroller mb-5 flex overflow-x-auto ${look === "segmented" ? "w-fit max-w-full gap-1 rounded-crd bg-primary-soft p-1.5" : "gap-2 pb-1"}`}
      >
        {labels.map((label, i) => (
          <button
            key={i}
            ref={(el) => {
              tabs.current[i] = el;
            }}
            type="button"
            role="tab"
            id={`${id}-tab-${i}`}
            aria-selected={i === active}
            aria-controls={`${id}-panel-${i}`}
            tabIndex={i === active ? 0 : -1}
            onClick={() => setActive(i)}
            onKeyDown={onKeyDown}
            className={`shrink-0 rounded-ctl px-4 py-2 font-semibold transition-colors ${
              look === "segmented"
                ? i === active
                  ? "bg-surface text-foreground shadow-sm"
                  : "text-muted hover:text-foreground"
                : i === active
                  ? "bg-primary text-on-primary"
                  : "bg-primary-soft text-foreground hover:text-primary"
            }`}
          >
            {label}
          </button>
        ))}
      </div>
      {panels.map((panel, i) => (
        <div key={i} role="tabpanel" id={`${id}-panel-${i}`} aria-labelledby={`${id}-tab-${i}`} hidden={i !== active} tabIndex={0}>
          {panel}
        </div>
      ))}
    </div>
  );
}
