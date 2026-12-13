import { describe, expect, it, vi } from "vitest";

vi.mock("server-only", () => ({}));

import { readServerEnv } from "./env";

describe("readServerEnv", () => {
  it("uses safe defaults: generic store name and indexing off", () => {
    const env = readServerEnv({});
    expect(env.storeName).toBe("Store");
    expect(env.siteIndexable).toBe(false);
    expect(env.apiBaseUrl).toBe("http://localhost:8000/api/v1");
  });

  it("only enables indexing for the exact value 'true'", () => {
    expect(readServerEnv({ SITE_INDEXABLE: "1" }).siteIndexable).toBe(false);
    expect(readServerEnv({ SITE_INDEXABLE: "true" }).siteIndexable).toBe(true);
  });

  it("rejects a relative API URL", () => {
    expect(() => readServerEnv({ API_BASE_URL: "/api" })).toThrow("absolute URL");
  });
});
