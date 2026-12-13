import "server-only";
import { readServerEnv } from "@/lib/env";

/** Error envelope returned by the Laravel API (docs/API_CONTRACT.md §1.3). */
export type ApiErrorBody = {
  error: {
    code: string;
    message: string;
    fields?: Record<string, string[]>;
    request_id?: string;
  };
};

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    message: string,
    public readonly fields: Record<string, string[]> = {},
  ) {
    super(message);
    this.name = "ApiError";
  }
}

function isApiErrorBody(value: unknown): value is ApiErrorBody {
  if (typeof value !== "object" || value === null || !("error" in value)) {
    return false;
  }
  const error = (value as { error: unknown }).error;
  return (
    typeof error === "object" &&
    error !== null &&
    typeof (error as { code?: unknown }).code === "string" &&
    typeof (error as { message?: unknown }).message === "string"
  );
}

/**
 * Fetch JSON from the Laravel API on the server. The browser never calls the
 * API directly with secrets (ARCHITECTURE.md ADR-7).
 */
export async function apiFetch<T>(
  path: string,
  init: RequestInit = {},
  fetchImpl: typeof fetch = fetch,
): Promise<T> {
  if (!path.startsWith("/")) {
    throw new Error("API path must start with '/'");
  }
  const { apiBaseUrl } = readServerEnv();
  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");

  // A slow API must not hang a render: give up after 8 seconds unless the caller set its own signal.
  const signal = init.signal ?? AbortSignal.timeout(8000);
  const response = await fetchImpl(`${apiBaseUrl}${path}`, { ...init, headers, signal });
  const body: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    if (isApiErrorBody(body)) {
      throw new ApiError(response.status, body.error.code, body.error.message, body.error.fields);
    }
    throw new ApiError(response.status, "server_error", `API request failed with ${response.status}`);
  }

  return body as T;
}
