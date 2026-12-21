import { describe, expect, it } from "vitest";
import { trackingIds } from "./server-ids";

describe("trackingIds", () => {
  it("extracts the GA4 client id and keeps valid Meta cookies", () => {
    expect(trackingIds({ ga: "GA1.1.1234567890.1700000000", fbp: "fb.1.1700000000000.987654321", fbc: "fb.1.1700000000000.IwAR-x_1" })).toEqual({
      ga_client_id: "1234567890.1700000000",
      fbp: "fb.1.1700000000000.987654321",
      fbc: "fb.1.1700000000000.IwAR-x_1",
    });
  });
  it("drops anything that doesn't match", () => {
    expect(trackingIds({ ga: "<script>", fbp: "fb.1.x.y" })).toEqual({ ga_client_id: null, fbp: null, fbc: null });
  });
});
