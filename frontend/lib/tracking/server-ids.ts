/** First-party ids from the GA (_ga) and Meta (_fbp, _fbc) cookies, checked against their known formats. */
export function trackingIds(raw: { ga?: string; fbp?: string; fbc?: string }): { ga_client_id: string | null; fbp: string | null; fbc: string | null } {
  // _ga = "GA1.1.<random>.<timestamp>"; the GA4 client_id is the last two parts.
  const ga = raw.ga?.match(/^GA\d\.\d\.(\d{1,20}\.\d{1,20})$/)?.[1] ?? null;
  const fbp = raw.fbp && /^fb\.\d\.\d{10,13}\.\d{1,25}$/.test(raw.fbp) ? raw.fbp : null;
  const fbc = raw.fbc && /^fb\.\d\.\d{10,13}\.[A-Za-z0-9_-]{1,500}$/.test(raw.fbc) ? raw.fbc : null;
  return { ga_client_id: ga, fbp, fbc };
}
