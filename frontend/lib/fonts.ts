import { Hind_Siliguri, Inter, Lora, Merriweather, Noto_Sans_Bengali, Nunito, Poppins } from "next/font/google";

/**
 * The fonts staff can pick in Appearance → Design (ThemeRegistry::FONTS).
 * next/font self-hosts them (no request to Google from visitors' browsers).
 * Each only declares a CSS variable; a font file is downloaded by the browser
 * only when the active theme uses it, so preload is off. next/font needs
 * literal options, hence the repetition.
 */
const nunito = Nunito({ display: "swap", preload: false, subsets: ["latin"], variable: "--font-nunito" });
const inter = Inter({ display: "swap", preload: false, subsets: ["latin"], variable: "--font-inter" });
const poppins = Poppins({ display: "swap", preload: false, subsets: ["latin"], weight: ["400", "600", "700"], variable: "--font-poppins" });
const lora = Lora({ display: "swap", preload: false, subsets: ["latin"], variable: "--font-lora" });
const merriweather = Merriweather({ display: "swap", preload: false, subsets: ["latin"], variable: "--font-merriweather" });
const hindSiliguri = Hind_Siliguri({
  display: "swap",
  preload: false,
  subsets: ["bengali", "latin"],
  weight: ["400", "600", "700"],
  variable: "--font-hind-siliguri",
});
const notoBengali = Noto_Sans_Bengali({ display: "swap", preload: false, subsets: ["bengali"], variable: "--font-noto-bengali" });

export const fontVariables = [nunito, inter, poppins, lora, merriweather, hindSiliguri, notoBengali]
  .map((font) => font.variable)
  .join(" ");
