import { ArtDirectedImage, StoreImage } from "@/components/ui/StoreImage";
import type { Design } from "@/lib/api/types";

/**
 * Store logo from Appearance → Design, or the store name as text. With a
 * dark-mode logo both are in the HTML and CSS shows the one for the current
 * mode (globals.css .logo-*), so switching needs no reload.
 */
export function StoreLogo({
  design,
  storeName,
  className,
  priority = false,
}: {
  design: Design | undefined;
  storeName: string;
  className: string;
  priority?: boolean;
}) {
  if (!design?.logo) {
    return <span className="font-display text-2xl font-extrabold tracking-tight text-primary">{storeName}</span>;
  }
  const dark = design.logo_dark ?? null;
  return (
    <>
      <span className={`relative block w-auto [&_img]:h-full [&_img]:w-auto ${className} ${dark ? "logo-light" : ""}`}>
        <ArtDirectedImage image={design.logo} mobileImage={design.mobile_logo} sizes="200px" priority={priority} />
      </span>
      {dark && (
        <span className={`logo-dark relative w-auto [&_img]:h-full [&_img]:w-auto ${className}`}>
          <StoreImage image={dark} sizes="200px" />
        </span>
      )}
    </>
  );
}
