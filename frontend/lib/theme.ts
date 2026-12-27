import type { DarkMode, Design, ThemeColors } from "@/lib/api/types";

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

function themeColors(design: Pick<Design, "colors"> | null): ThemeColors {
  return Object.fromEntries(
    (Object.keys(DEFAULT_COLORS) as (keyof ThemeColors)[]).map((key) => [
      key,
      safeColor(design?.colors?.[key], DEFAULT_COLORS[key]),
    ]),
  ) as ThemeColors;
}

function toHex(rgb: number[]): string {
  return `#${rgb.map((c) => Math.round(c).toString(16).padStart(2, "0")).join("")}`.toUpperCase();
}

/** Mixes `amount` (0–1) of colour b into colour a. */
export function mix(a: string, b: string, amount: number): string {
  const ch = (hex: string, i: number) => parseInt(hex.slice(i, i + 2), 16);
  return toHex([1, 3, 5].map((i) => ch(a, i) * (1 - amount) + ch(b, i) * amount));
}

/** Lightens a brand colour just enough to reach `ratio` contrast on a dark background. */
function readableOnDark(color: string, background: string, ratio: number): string {
  for (let step = 0; step <= 20; step++) {
    const candidate = mix(color, "#FFFFFF", step * 0.05);
    if (contrastRatio(candidate, background) >= ratio) return candidate;
  }
  return "#FFFFFF";
}

/** Text on a filled colour in dark mode: white or the dark page colour, whichever reads better. */
function onColorDark(background: string, dark: string): string {
  return contrastRatio(background, "#FFFFFF") >= contrastRatio(background, dark) ? "#FFFFFF" : dark;
}

/**
 * Dark colours derived from the store's own theme colours, so every theme
 * (and any colours staff pick in Design) gets a matching dark mode without
 * a second palette to maintain. Neutrals get a faint tint of the primary
 * colour; brand colours are lightened until text in them reads at WCAG AA
 * (4.5:1) on the dark surface.
 */
export function darkColors(light: ThemeColors): ThemeColors & { onPrimary: string; onSecondary: string; onAccent: string } {
  const background = mix("#111014", light.primary, 0.06);
  const surface = mix("#1C1B20", light.primary, 0.08);
  const text = "#F3F0F5";
  const muted = readableOnDark(mix("#A8A0AE", light.primary, 0.08), surface, 4.5);
  const colors = {
    background,
    surface,
    text,
    muted,
    primary: readableOnDark(light.primary, surface, 4.5),
    secondary: readableOnDark(light.secondary, surface, 4.5),
    accent: readableOnDark(light.accent, surface, 3),
    success: readableOnDark(light.success, surface, 4.5),
    warning: readableOnDark(light.warning, surface, 4.5),
    danger: readableOnDark(light.danger, surface, 4.5),
  };
  return {
    ...colors,
    onPrimary: onColorDark(colors.primary, background),
    onSecondary: onColorDark(colors.secondary, background),
    onAccent: onColorDark(colors.accent, background),
  };
}

function cssBlock(selector: string, vars: Record<string, string>): string {
  return `${selector}{${Object.entries(vars)
    .map(([key, value]) => `${key}:${value}`)
    .join(";")}}`;
}

export function themeCss(design: Pick<Design, "colors" | "fonts" | "radius" | "dark_mode"> | null): string {
  const colors = themeColors(design);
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

  if (darkModeOf(design) === "off") return cssBlock(":root", vars);

  const { onPrimary, onSecondary, onAccent, ...dark } = darkColors(colors);
  return (
    cssBlock(":root", vars) +
    cssBlock(":root.dark", {
      ...Object.fromEntries(Object.entries(dark).map(([key, value]) => [`--c-${key}`, value])),
      "--c-on-primary": onPrimary,
      "--c-on-secondary": onSecondary,
      "--c-on-accent": onAccent,
      "color-scheme": "dark",
    })
  );
}

export function darkModeOf(design: Pick<Design, "dark_mode"> | null | undefined): DarkMode {
  const mode = design?.dark_mode;
  return mode === "auto" || mode === "off" ? mode : "switch";
}

/** localStorage key for the visitor's choice ("light" or "dark"). */
export const THEME_STORAGE_KEY = "store-theme";

/**
 * Runs in <head> before the page paints, so a visitor who chose dark never
 * sees a light flash. Only the mode string is put in it, from a fixed list.
 */
export function themeInitScript(mode: DarkMode): string {
  if (mode === "off") return "";
  const fallback = mode === "auto" ? `matchMedia("(prefers-color-scheme: dark)").matches` : "false";
  return `try{var t=localStorage.getItem(${JSON.stringify(THEME_STORAGE_KEY)});if(t==="dark"||(t!=="light"&&${fallback}))document.documentElement.classList.add("dark")}catch(e){}`;
}

/**
 * Staff custom CSS (Appearance → Customise; sanitised by the API). Escaped
 * so it can never close the <style> element it is placed in.
 */
export function safeStyleText(css: string | null | undefined): string {
  return (css ?? "").replace(/<\/(style)/gi, "<\\/$1").replace(/<!--/g, "<\\!--");
}
