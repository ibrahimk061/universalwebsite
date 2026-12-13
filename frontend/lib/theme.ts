import type { Design, ThemeColors } from "@/lib/api/types";

/**
 * Turns the Appearance design tokens into CSS variables on :root
 * (docs/THEME_SYSTEM.md §1). Values come from our API, which validates
 * them, but anything that is not a plain #RRGGBB colour or a known option
 * is replaced by the Baby theme default so nothing odd reaches the CSS.
 */

export const DEFAULT_COLORS: ThemeColors = {
  primary: "#B83E70",
  secondary: "#3E6F98",
  accent: "#F6C453",
  background: "#FFF8FA",
  surface: "#FFFFFF",
  text: "#3D2F45",
  muted: "#6B5B73",
  success: "#2E7D5B",
  warning: "#8A5A00",
  danger: "#B3261E",
};

/** Font names the admin offers (ThemeRegistry::FONTS) → CSS variable set by next/font in lib/fonts.ts. */
export const FONT_VARIABLES: Record<string, string> = {
  Nunito: "--font-nunito",
  Inter: "--font-inter",
  Poppins: "--font-poppins",
  Lora: "--font-lora",
  Merriweather: "--font-merriweather",
  "Hind Siliguri": "--font-hind-siliguri",
  "Noto Sans Bengali": "--font-noto-bengali",
};

const RADII: Record<string, { control: string; card: string }> = {
  none: { control: "0px", card: "0px" },
  small: { control: "6px", card: "8px" },
  rounded: { control: "12px", card: "18px" },
  pill: { control: "9999px", card: "24px" },
};

const HEX = /^#[0-9a-fA-F]{6}$/;

export function safeColor(value: unknown, fallback: string): string {
  return typeof value === "string" && HEX.test(value) ? value.toUpperCase() : fallback;
}

function luminance(hex: string): number {
  const channel = (i: number) => {
    const c = parseInt(hex.slice(i, i + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * channel(1) + 0.7152 * channel(3) + 0.0722 * channel(5);
}

export function contrastRatio(a: string, b: string): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

/** Text colour for a filled background: white, or the theme text colour, whichever reads better. */
export function onColor(background: string, text: string): string {
  return contrastRatio(background, "#FFFFFF") >= contrastRatio(background, text) ? "#FFFFFF" : text;
}

function fontStack(name: string | undefined, fallback: "sans" | "serif"): string {
  const variable = name !== undefined ? FONT_VARIABLES[name] : undefined;
  const generic =
    fallback === "serif"
      ? 'Georgia, "Times New Roman", serif'
      : 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif';
  return variable !== undefined ? `var(${variable}), ${generic}` : generic;
}

const SERIF_FONTS = new Set(["Lora", "Merriweather"]);

export function themeCss(design: Pick<Design, "colors" | "fonts" | "radius"> | null): string {
  const colors = Object.fromEntries(
    (Object.keys(DEFAULT_COLORS) as (keyof ThemeColors)[]).map((key) => [
      key,
      safeColor(design?.colors?.[key], DEFAULT_COLORS[key]),
    ]),
  ) as ThemeColors;
  const radius = RADII[design?.radius ?? ""] ?? RADII.rounded;
  const heading = design?.fonts?.heading;
  const body = design?.fonts?.body;

  const vars: Record<string, string> = {
    ...Object.fromEntries(Object.entries(colors).map(([key, value]) => [`--c-${key}`, value])),
    "--c-on-primary": onColor(colors.primary, colors.text),
    "--c-on-secondary": onColor(colors.secondary, colors.text),
    "--c-on-accent": onColor(colors.accent, colors.text),
    "--radius-control": radius.control,
    "--radius-card": radius.card,
    "--font-heading": fontStack(heading, SERIF_FONTS.has(heading ?? "") ? "serif" : "sans"),
    "--font-body": fontStack(body, SERIF_FONTS.has(body ?? "") ? "serif" : "sans"),
  };

  return `:root{${Object.entries(vars)
    .map(([key, value]) => `${key}:${value}`)
    .join(";")}}`;
}

/**
 * Staff custom CSS (Appearance → Customise; sanitised by the API). Escaped
 * so it can never close the <style> element it is placed in.
 */
export function safeStyleText(css: string | null | undefined): string {
  return (css ?? "").replace(/<\/(style)/gi, "<\\/$1").replace(/<!--/g, "<\\!--");
}
