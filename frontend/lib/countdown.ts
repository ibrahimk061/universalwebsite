/** Time left until `end` as "2d 05:04:03" (days only when there are any), or null once it has passed. */
export function timeLeft(end: number, now: number): string | null {
  const total = Math.floor((end - now) / 1000);
  if (total <= 0) return null;
  const days = Math.floor(total / 86400);
  const pad = (n: number) => String(n).padStart(2, "0");
  const clock = `${pad(Math.floor((total % 86400) / 3600))}:${pad(Math.floor((total % 3600) / 60))}:${pad(total % 60)}`;
  return days > 0 ? `${days}d ${clock}` : clock;
}
