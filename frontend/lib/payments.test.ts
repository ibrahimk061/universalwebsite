import { describe, expect, it } from "vitest";
import { safeGatewayUrl } from "./payments";

describe("safeGatewayUrl", () => {
  it("follows https gateway pages and Nagad's http sandbox", () => {
    expect(safeGatewayUrl("https://sandbox.payment.bkash.com/?paymentId=TR1")).toBe("https://sandbox.payment.bkash.com/?paymentId=TR1");
    expect(safeGatewayUrl("http://sandbox.mynagad.com:10080/check-out/x")).toBe("http://sandbox.mynagad.com:10080/check-out/x");
  });

  it("ignores anything else", () => {
    for (const bad of [null, undefined, "", "javascript:alert(1)", "http://evil.test/", "http://sandbox.mynagad.com.evil.test/", "/order/X/", "data:text/html,hi"]) {
      expect(safeGatewayUrl(bad)).toBeNull();
    }
  });
});
