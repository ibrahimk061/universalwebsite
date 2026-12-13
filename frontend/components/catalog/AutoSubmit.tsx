"use client";

import type { ReactNode } from "react";

/** Submits the surrounding filter form when a sort or filter changes (it also has an Apply button for no-JS). */
export function AutoSubmit({ children }: { children: ReactNode }) {
  return (
    <div
      onChange={(event) => {
        const target = event.target as HTMLInputElement;
        // Typing a price waits for Apply; checkboxes and the sort select apply at once.
        if (target.type === "number") return;
        target.form?.requestSubmit();
      }}
    >
      {children}
    </div>
  );
}
