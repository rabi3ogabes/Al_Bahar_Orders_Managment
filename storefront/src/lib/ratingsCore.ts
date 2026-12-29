// Rating an order after it arrived (docs/api/RATINGS.md): the pure rules of the rating card (tests/ratings.test.mjs). No imports, so it runs in plain node.

export interface RatingTag { key: string; label: string; positive: boolean }
export interface RatingProduct { product_id: string; name: string; variant_name: string | null; image_url: string | null; reviewed: boolean; slug?: string | null }
/** `rating` of an order (`GET /orders/{id}` and `GET /orders/{id}/rating`); null or absent when ratings are off. */
export interface RatingCard {
  state: 'waiting' | 'open' | 'rated' | 'closed'; type: 'delivery' | 'pickup' | null; expires_at: string | null
  driver: { first_name: string } | null
  tags: { order: RatingTag[]; driver: RatingTag[] }
  given: { rating: number; tags: string[]; comment: string | null; driver_rating: number | null; driver_tags: string[]; driver_comment: string | null; created_at: string; follow_up?: boolean } | null
  products: RatingProduct[]
}
export interface RatingForm { rating: number; tags: string[]; comment: string; driverRating: number; driverTags: string[]; driverComment: string }

export const EMPTY_FORM: RatingForm = { rating: 0, tags: [], comment: '', driverRating: 0, driverTags: [], driverComment: '' };
export const COMMENT_MAX = 1000;
export const DRIVER_COMMENT_MAX = 500;

/** What the order page shows: the form while it is open, a thank-you once rated, nothing before it arrived or after the window closed. */
export function cardMode(card: RatingCard | null | undefined): 'hidden' | 'form' | 'thanks' {
  if (!card) return 'hidden';
  if (card.state === 'open') return 'form';
  if (card.state === 'rated' && card.given) return 'thanks';
  return 'hidden';
}

/** The driver part is for deliveries brought by one of our drivers only. */
export const asksDriver = (card: Pick<RatingCard, 'type' | 'driver'> | null | undefined): boolean => !!card && card.type === 'delivery' && !!card.driver;

/**
 * The words offered under the stars: the kind ones for 4–5 stars, the ones that name a problem for 1–2, all of them for 3, none before a star is chosen.
 * Chosen words that no longer fit stay chosen (the customer picked them on purpose) and are listed first.
 */
export function tagsFor(all: readonly RatingTag[], stars: number, chosen: readonly string[] = []): RatingTag[] {
  if (stars < 1) return [];
  const fits = (t: RatingTag) => stars === 3 || (stars >= 4 ? t.positive : !t.positive);
  return [...all.filter((t) => chosen.includes(t.key) && !fits(t)), ...all.filter(fits)];
}

export const toggleTag = (list: readonly string[], key: string): string[] => (list.includes(key) ? list.filter((k) => k !== key) : [...list, key]);

export const canSubmit = (f: Pick<RatingForm, 'rating'>): boolean => Number.isInteger(f.rating) && f.rating >= 1 && f.rating <= 5;

/** The body of `POST /orders/{id}/rating`: only what was given, trimmed and within the limits; the driver part only when it is asked for. */
export function ratingPayload(f: RatingForm, card: Pick<RatingCard, 'type' | 'driver' | 'tags'>): Record<string, unknown> {
  const known = (list: readonly RatingTag[], keys: readonly string[]) => keys.filter((k) => list.some((t) => t.key === k));
  const body: Record<string, unknown> = { rating: f.rating };
  const tags = known(card.tags.order, f.tags);
  if (tags.length) body.tags = tags;
  const comment = f.comment.trim().slice(0, COMMENT_MAX);
  if (comment) body.comment = comment;
  if (asksDriver(card) && f.driverRating >= 1 && f.driverRating <= 5) {
    body.driver_rating = f.driverRating;
    const dt = known(card.tags.driver, f.driverTags);
    if (dt.length) body.driver_tags = dt;
    const dc = f.driverComment.trim().slice(0, DRIVER_COMMENT_MAX);
    if (dc) body.driver_comment = dc;
  }
  return body;
}

/** Products still waiting for the customer's review, for the "Rate what you bought" list under the thank-you. */
export const productsToReview = (card: Pick<RatingCard, 'products'> | null | undefined): RatingProduct[] => (card?.products ?? []).filter((p) => !p.reviewed);
