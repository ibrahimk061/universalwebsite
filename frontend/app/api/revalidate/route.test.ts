import { beforeEach, describe, expect, it, vi } from "vitest";

vi.mock("server-only", () => ({}));
vi.mock("next/headers", () => ({ draftMode: async () => ({ isEnabled: false }) }));
const revalidateTag = vi.fn();
vi.mock("next/cache", () => ({ revalidateTag, cacheTag: vi.fn(), cacheLife: vi.fn() }));

const { POST } = await import("./route");
const SECRET = "r".repeat(40);

function call(secret: string | null, body: unknown): Promise<Response> {
  const headers = new Headers({ "content-type": "application/json" });
  if (secret !== null) headers.set("x-revalidate-secret", secret);
  return POST(new Request("http://shop.test/api/revalidate/", { method: "POST", headers, body: JSON.stringify(body) }));
}

describe("POST /api/revalidate/", () => {
  beforeEach(() => {
    revalidateTag.mockClear();
    vi.stubEnv("STOREFRONT_SECRET", SECRET);
  });

  it("drops known tags at once with the right secret", async () => {
    const res = await call(SECRET, { tags: ["appearance", "unknown"] });
    expect(res.status).toBe(200);
    expect(revalidateTag).toHaveBeenCalledTimes(1);
    expect(revalidateTag).toHaveBeenCalledWith("appearance", { expire: 0 });
  });

  it("refuses a wrong or missing secret", async () => {
    expect((await call("nope", { tags: ["appearance"] })).status).toBe(401);
    expect((await call(null, { tags: ["appearance"] })).status).toBe(401);
    expect(revalidateTag).not.toHaveBeenCalled();
  });

  it("refuses everything when the storefront has no secret configured", async () => {
    vi.stubEnv("STOREFRONT_SECRET", "");
    expect((await call("", { tags: ["appearance"] })).status).toBe(401);
  });

  it("needs at least one known tag", async () => {
    expect((await call(SECRET, { tags: ["x"] })).status).toBe(422);
    expect((await call(SECRET, null)).status).toBe(422);
  });
});
