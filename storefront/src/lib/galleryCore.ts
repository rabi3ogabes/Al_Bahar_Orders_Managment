/**
 * The photos a product page shows for the chosen option: photos shared by the whole product, plus the photos of the
 * option the server names in `photo_variant_id` (the option itself, or the same size in another pack when this one has
 * none of its own). With nothing specific, every photo of the product.
 */
export interface GalleryImage { variant_id?: string | null }
export interface GalleryVariant { id: string; photo_variant_id?: string | null }

export function galleryFor<T extends GalleryImage>(images: T[], variant: GalleryVariant | null | undefined): T[] {
  const key = variant ? (variant.photo_variant_id ?? variant.id) : null;
  const own = images.filter((i) => !i.variant_id || (key !== null && i.variant_id === key));
  return own.length ? own : images;
}
