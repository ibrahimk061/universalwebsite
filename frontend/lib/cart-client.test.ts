import { describe, expect, it } from "vitest";
import { fieldError, isBdMobile, itemCount } from "./cart-client";

describe("cart client helpers", () => {
  it("counts items", () => {
    expect(itemCount([{ quantity: 2 }, { quantity: 3 }])).toBe(5);
    expect(itemCount([])).toBe(0);
  });

  it("accepts Bangladesh mobile numbers in common forms", () => {
    expect(isBdMobile("01712345678")).toBe(true);
    expect(isBdMobile("+8801712345678")).toBe(true);
    expect(isBdMobile("017-1234 5678")).toBe(true);
    expect(isBdMobile("01212345678")).toBe(false);
    expect(isBdMobile("0171234567")).toBe(false);
  });

  it("reads the first field error", () => {
    expect(fieldError({ code: "v", message: "m", fields: { "customer.phone": ["Bad phone"] } }, "customer.phone")).toBe("Bad phone");
    expect(fieldError(null, "x")).toBeNull();
  });
});
