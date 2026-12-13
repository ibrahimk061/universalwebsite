/**
 * Recent searches, kept only in this browser (localStorage), never sent
 * anywhere. Only searches that found products are remembered.
 */
const KEY = "recent-searches";
const MAX = 5;

export function recentSearches(): string[] {
  try {
    const raw: unknown = JSON.parse(window.localStorage.getItem(KEY) ?? "[]");
    return Array.isArray(raw)
      ? raw.filter((v): v is string => typeof v === "string").slice(0, MAX)
      : [];
  } catch {
    return [];
  }
}

export function rememberSearch(term: string): void {
  try {
    const next = [
      term,
      ...recentSearches().filter((t) => t.toLowerCase() !== term.toLowerCase()),
    ].slice(0, MAX);
    window.localStorage.setItem(KEY, JSON.stringify(next));
  } catch {
    // Storage blocked: nothing to remember.
  }
}

export function clearRecentSearches(): void {
  try {
    window.localStorage.removeItem(KEY);
  } catch {
    // Ignore.
  }
}
