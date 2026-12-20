import Image, { getImageProps } from "next/image";
import type { Image as ApiImage } from "@/lib/api/types";

/**
 * Media-library image. Uses the stored size when known (no layout shift);
 * otherwise fills its parent, which must set an aspect ratio.
 */
export function StoreImage({
  image,
  sizes,
  priority = false,
  className = "",
  contain = false,
}: {
  image: ApiImage;
  sizes: string;
  priority?: boolean;
  className?: string;
  /** Fit the whole image inside its box (logos) instead of cropping to fill it. */
  contain?: boolean;
}) {
  if (image.width && image.height) {
    return (
      <Image
        src={image.url}
        alt={image.alt}
        width={image.width}
        height={image.height}
        sizes={sizes}
        preload={priority}
        fetchPriority={priority ? "high" : undefined}
        loading={priority ? "eager" : "lazy"}
        className={className}
      />
    );
  }
  return (
    <Image
      src={image.url}
      alt={image.alt}
      fill
      sizes={sizes}
      preload={priority}
      fetchPriority={priority ? "high" : undefined}
      loading={priority ? "eager" : "lazy"}
      className={`${contain ? "object-contain" : "object-cover"} ${className}`}
    />
  );
}

/**
 * Banner with an optional separate mobile image (art direction): one <picture>,
 * so the browser downloads only the image for the current screen.
 */
export function ArtDirectedImage({
  image,
  mobileImage,
  sizes = "100vw",
  priority = false,
  className = "",
}: {
  image: ApiImage;
  mobileImage: ApiImage | null;
  sizes?: string;
  priority?: boolean;
  className?: string;
}) {
  if (mobileImage === null || !image.width || !image.height || !mobileImage.width || !mobileImage.height) {
    return <StoreImage image={image} sizes={sizes} priority={priority} className={className} />;
  }
  // No <link> preload here: it would fetch both images. fetchPriority marks the visible one instead.
  const common = { alt: image.alt, sizes };
  const {
    props: { srcSet: desktop },
  } = getImageProps({ ...common, src: image.url, width: image.width, height: image.height });
  const {
    props: { srcSet: mobile, ...rest },
  } = getImageProps({ ...common, src: mobileImage.url, width: mobileImage.width, height: mobileImage.height });

  return (
    <picture>
      <source media="(min-width: 768px)" srcSet={desktop} />
      <source media="(max-width: 767px)" srcSet={mobile} />
      <img
        {...rest}
        alt={image.alt}
        loading={priority ? "eager" : "lazy"}
        fetchPriority={priority ? "high" : undefined}
        className={className}
      />
    </picture>
  );
}
