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

describe("storefront secret and site URL", () => {
  it("ignores a missing or short secret", () => {
    expect(readServerEnv({}).storefrontSecret).toBeNull();
    expect(readServerEnv({ STOREFRONT_SECRET: "short" }).storefrontSecret).toBeNull();
    const secret = "x".repeat(32);
    expect(readServerEnv({ STOREFRONT_SECRET: secret }).storefrontSecret).toBe(secret);
  });

  it("normalises the site URL and rejects a relative one", () => {
    expect(readServerEnv({ SITE_URL: "https://shop.example/" }).siteUrl).toBe("https://shop.example");
    expect(() => readServerEnv({ SITE_URL: "shop.example" })).toThrow("SITE_URL");
  });
});
