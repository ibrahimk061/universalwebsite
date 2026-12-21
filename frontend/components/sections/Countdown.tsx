"use client";

import { useSyncExternalStore } from "react";
import { timeLeft } from "@/lib/countdown";

const END = new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", timeZone: "Asia/Dhaka" });

// One shared one-second clock for every countdown on the page.
const listeners = new Set<() => void>();
let timer: ReturnType<typeof setInterval> | undefined;
function subscribe(listener: () => void) {
  listeners.add(listener);
  timer ??= setInterval(() => listeners.forEach((l) => l()), 1000);
  return () => {
    listeners.delete(listener);
    if (listeners.size === 0 && timer !== undefined) {
      clearInterval(timer);
      timer = undefined;
    }
  };
}
const nowSeconds = () => Math.floor(Date.now() / 1000);

/**
 * Counts down to a sale's real end time (from the API). The server renders the
 * end date itself; the ticking clock starts in the browser. Not a live region,
 * so screen readers are not interrupted every second.
 */
export function Countdown({ endsAt }: { endsAt: string }) {
  const now = useSyncExternalStore(subscribe, nowSeconds, () => null);
  const end = Date.parse(endsAt);
  const left = now === null ? undefined : timeLeft(end, now * 1000);

  return (
    <p className="flex items-center justify-center gap-1.5 rounded-ctl bg-accent-soft px-3 py-1.5 text-sm font-semibold">
      <time dateTime={endsAt} className="sr-only">
        Sale ends {END.format(end)}
      </time>
      <span aria-hidden="true">
        {left === undefined ? `Ends ${END.format(end)}` : left === null ? "Sale ended" : (
          <>
            Ends in <span className="tabular-nums">{left}</span>
          </>
        )}
      </span>
    </p>
  );
}
