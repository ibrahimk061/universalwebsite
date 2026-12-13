import { afterEach, describe, expect, it, vi } from "vitest";

vi.mock("server-only", () => ({}));

import { ApiError, apiFetch } from "./client";

function jsonResponse(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

describe("apiFetch", () => {
  afterEach(() => {
    vi.unstubAllEnvs();
  });

  it("calls the configured API base URL and returns the JSON body", async () => {
    vi.stubEnv("API_BASE_URL", "https://api.example.test/api/v1/");
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse(200, { data: { status: "ok" } }));

    const result = await apiFetch<{ data: { status: string } }>("/health", {}, fetchMock);

    expect(result.data.status).toBe("ok");
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toBe("https://api.example.test/api/v1/health");
    expect(new Headers(init.headers).get("Accept")).toBe("application/json");
  });

  it("turns the API error envelope into an ApiError with field errors", async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      jsonResponse(422, {
        error: { code: "validation_failed", message: "Invalid", fields: { phone: ["Required"] } },
      }),
    );

    const error = await apiFetch("/orders", {}, fetchMock).catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 422, code: "validation_failed", fields: { phone: ["Required"] } });
  });

  it("reports a generic server_error when the body is not an error envelope", async () => {
    const fetchMock = vi.fn().mockResolvedValue(new Response("<html>bad gateway</html>", { status: 502 }));

    await expect(apiFetch("/health", {}, fetchMock)).rejects.toMatchObject({ status: 502, code: "server_error" });
  });

  it("rejects relative paths without a leading slash", async () => {
    await expect(apiFetch("health", {}, vi.fn())).rejects.toThrow("must start with '/'");
  });
});
