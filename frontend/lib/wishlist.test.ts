import { afterEach, describe, expect, it, vi } from "vitest";

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

async function freshStore() {
  vi.resetModules();
  return import("./wishlist");
}

afterEach(() => vi.unstubAllGlobals());

describe("wishlist store", () => {
  it("adds optimistically and keeps the server's ids", async () => {
    const fetch = vi.fn().mockResolvedValueOnce(json(201, { data: [7, 3] }));
    vi.stubGlobal("fetch", fetch);
    const { toggleWishlist } = await freshStore();

    await expect(toggleWishlist(7)).resolves.toEqual({ ok: true, saved: true });
    expect(fetch).toHaveBeenCalledWith("/api/me/wishlist/", expect.objectContaining({ method: "POST", body: JSON.stringify({ product_id: 7 }) }));

    fetch.mockResolvedValueOnce(json(200, { data: [3] }));
    await expect(toggleWishlist(7)).resolves.toEqual({ ok: true, saved: false });
    expect(fetch).toHaveBeenLastCalledWith("/api/me/wishlist/7/", expect.objectContaining({ method: "DELETE" }));
  });

  it("reports signed out on 401 and stops calling the server", async () => {
    const fetch = vi.fn().mockResolvedValue(json(401, { error: { code: "unauthenticated", message: "Please sign in." } }));
    vi.stubGlobal("fetch", fetch);
    const { toggleWishlist } = await freshStore();

    await expect(toggleWishlist(5)).resolves.toMatchObject({ ok: false, signedOut: true });
    await expect(toggleWishlist(5)).resolves.toMatchObject({ ok: false, signedOut: true });
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it("shows the server's validation message", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(json(422, { error: { code: "validation_failed", message: "Invalid", fields: { product_id: ["This product is not available."] } } })));
    const { toggleWishlist } = await freshStore();
    await expect(toggleWishlist(9)).resolves.toEqual({ ok: false, signedOut: false, message: "This product is not available." });
  });
});
