import { describe, expect, it } from "vitest";
import { contrastRatio, darkColors, darkModeOf, DEFAULT_COLORS, onColor, safeStyleText, themeCss, themeInitScript } from "./theme";

describe("themeCss", () => {
  it("writes colour, radius and font variables from the design", () => {
    const css = themeCss({
      colors: { ...DEFAULT_COLORS, primary: "#ffb6c1" },
      fonts: { heading: "Lora", body: "Hind Siliguri" },
      radius: "pill",
    });
    expect(css.startsWith(":root{")).toBe(true);
    expect(css).toContain("--c-primary:#FFB6C1");
    expect(css).toContain("--radius-control:9999px");
    expect(css).toContain("--font-heading:var(--font-lora), Georgia");
    expect(css).toContain("--font-body:var(--font-hind-siliguri), ui-sans-serif");
  });

  it("replaces anything that is not a plain hex colour or known option with the defaults", () => {
    const css = themeCss({
      colors: { ...DEFAULT_COLORS, primary: "red;}body{display:none", text: "url(x)" },
      fonts: { heading: "Comic Sans", body: "Nunito" },
      radius: "weird",
    });
    expect(css).toContain(`--c-primary:${DEFAULT_COLORS.primary}`);
    expect(css).toContain(`--c-text:${DEFAULT_COLORS.text}`);
    expect(css).not.toContain("display:none");
    expect(css).toContain("--radius-card:18px");
    expect(css).toContain("--font-heading:ui-sans-serif");
  });

  it("falls back to the Baby theme when the API is down", () => {
    expect(themeCss(null)).toContain(`--c-background:${DEFAULT_COLORS.background}`);
  });
});

describe("onColor", () => {
  it("picks the more readable text colour for a filled background", () => {
    expect(onColor("#B83E70", "#3D2F45")).toBe("#FFFFFF");
    expect(onColor("#F6C453", "#3D2F45")).toBe("#3D2F45");
    expect(contrastRatio("#000000", "#FFFFFF")).toBeCloseTo(21, 0);
  });
});

describe("safeStyleText", () => {
  it("cannot close the style element", () => {
    expect(safeStyleText("a{}</style><script>alert(1)</script>")).not.toMatch(/<\/style/i);
    expect(safeStyleText("a{}</STYLE>")).not.toMatch(/<\/style/i);
    expect(safeStyleText(null)).toBe("");
  });
});

describe("dark mode", () => {
  it("derives readable dark colours from every kind of theme palette", () => {
    const palettes = [
      DEFAULT_COLORS,
      { ...DEFAULT_COLORS, primary: "#000000", secondary: "#111111", accent: "#FFEE00" },
      { ...DEFAULT_COLORS, primary: "#1E40AF", secondary: "#0F766E", warning: "#92400E" },
    ];
    for (const palette of palettes) {
      const dark = darkColors(palette);
      for (const key of ["text", "muted", "primary", "secondary", "success", "warning", "danger"] as const) {
        expect(contrastRatio(dark[key], dark.surface)).toBeGreaterThanOrEqual(4.5);
      }
      expect(contrastRatio(dark.onPrimary, dark.primary)).toBeGreaterThanOrEqual(4.5);
      expect(contrastRatio(dark.text, dark.background)).toBeGreaterThanOrEqual(7);
    }
  });

  it("writes a dark block unless dark mode is off", () => {
    const base = { colors: DEFAULT_COLORS, fonts: { heading: "Nunito", body: "Nunito" }, radius: "rounded" };
    expect(themeCss(base)).toContain(":root.dark{");
    expect(themeCss({ ...base, dark_mode: "auto" })).toContain("color-scheme:dark");
    expect(themeCss({ ...base, dark_mode: "off" })).not.toContain(".dark");
  });

  it("only follows the device setting in auto mode", () => {
    expect(themeInitScript("off")).toBe("");
    expect(themeInitScript("switch")).not.toContain("prefers-color-scheme");
    expect(themeInitScript("auto")).toContain("prefers-color-scheme: dark");
    expect(darkModeOf({ dark_mode: "bogus" as never })).toBe("switch");
  });
});
