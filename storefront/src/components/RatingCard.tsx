import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { HeartHandshake, MessageSquareHeart, Star } from 'lucide-react';
import { ApiError, post } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { cx } from '../lib/format';
import type { OrderDetail } from '../lib/types';
import { COMMENT_MAX, DRIVER_COMMENT_MAX, EMPTY_FORM, asksDriver, canSubmit, cardMode, productsToReview, ratingPayload, tagsFor, toggleTag, type RatingCard as Card, type RatingForm, type RatingTag } from '../lib/ratingsCore';
import { Alert, Badge, Button, Pic, Textarea } from './ui';

function Stars({ value, onChange, label, size = 40 }: { value: number; onChange: (n: number) => void; label: string; size?: number }) {
  const { t } = useI18n();
  const [hover, setHover] = useState(0);
  const shown = hover || value;
  return (
    <div>
      <div role="radiogroup" aria-label={label} className="flex gap-1" onMouseLeave={() => setHover(0)}>
        {[1, 2, 3, 4, 5].map((n) => (
          <button key={n} type="button" role="radio" aria-checked={value === n} aria-label={`${t('rate.stars', { n })} · ${t(`rate.word.${n}`)}`}
            onMouseEnter={() => setHover(n)} onFocus={() => setHover(n)} onBlur={() => setHover(0)} onClick={() => onChange(n)}
            className="flex h-12 w-12 items-center justify-center rounded-full transition-transform hover:scale-110 focus-visible:scale-110">
            <Star size={size * 0.75} strokeWidth={1.5} className={cx('transition-colors', n <= shown ? 'fill-brass text-brass' : 'fill-transparent text-line')} />
          </button>
        ))}
      </div>
      <p className="mt-1 h-5 text-sm font-medium text-ink-soft" aria-live="polite">{shown ? t(`rate.word.${shown}`) : ''}</p>
    </div>
  );
}

function Tags({ all, stars, chosen, onToggle }: { all: RatingTag[]; stars: number; chosen: string[]; onToggle: (key: string) => void }) {
  const list = tagsFor(all, stars, chosen);
  if (!list.length) return null;
  return (
    <div className="flex flex-wrap gap-2">
      {list.map((tag) => (
        <button key={tag.key} type="button" aria-pressed={chosen.includes(tag.key)} onClick={() => onToggle(tag.key)}
          className={cx('min-h-10 rounded-full border px-3.5 text-sm transition-colors', chosen.includes(tag.key) ? 'border-brass bg-brass/15 font-semibold text-brass-deep' : 'border-line bg-paper text-ink-soft hover:border-brass/60')}>
          {tag.label}
        </button>
      ))}
    </div>
  );
}

/** The products of a rated order still waiting for the customer's review: each opens its product page with the review window open. */
function ReviewList({ card }: { card: Card }) {
  const { t } = useI18n();
  const todo = productsToReview(card);
  const done = card.products.filter((p) => p.reviewed);
  if (!todo.length && !done.length) return null;
  return (
    <div className="mt-6 border-t border-line pt-5">
      <h3 className="font-display text-xl">{t('rate.products')}</h3>
      <p className="text-sm text-muted">{t('rate.products_text')}</p>
      <ul className="mt-3 space-y-2.5">
        {[...todo, ...done].map((p) => (
          <li key={p.product_id} className="flex items-center gap-3">
            <div className="w-12 shrink-0"><Pic src={p.image_url} alt={p.name} ratio="1/1" className="rounded-xl" /></div>
            <div className="min-w-0 flex-1"><p className="truncate text-sm font-medium">{p.name}</p>{p.variant_name && <p className="truncate text-xs text-muted">{p.variant_name}</p>}</div>
            {p.reviewed
              ? <Badge tone="success">{t('rate.reviewed')}</Badge>
              : <Link to={`/products/${p.product_id}?review=1`} className="inline-flex min-h-10 items-center rounded-full border border-line px-3.5 text-sm font-medium text-brass-deep hover:border-brass">{t('rate.review')}</Link>}
          </li>
        ))}
      </ul>
    </div>
  );
}

/**
 * "How was your order?" on the order page once it arrived (docs/api/RATINGS.md): the order's stars and words, the driver's for a delivery,
 * then a thank-you and the products left to review. A link with `?rate=1` (the push, the in-app message) scrolls here and focuses it.
 */
export function RatingCard({ o }: { o: OrderDetail }) {
  const { t, date } = useI18n();
  const qc = useQueryClient();
  const [sp, setSp] = useSearchParams();
  const ref = useRef<HTMLElement>(null);
  const [f, setF] = useState<RatingForm>(EMPTY_FORM);
  const [err, setErr] = useState('');
  const card = o.rating ?? null;
  const mode = cardMode(card);

  useEffect(() => {
    if (sp.get('rate') !== '1' || mode === 'hidden') return;
    ref.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    ref.current?.focus({ preventScroll: true });
    const next = new URLSearchParams(sp); next.delete('rate'); setSp(next, { replace: true });
  }, [sp, setSp, mode]);

  const send = useMutation({
    mutationFn: () => post<{ data: Card }>(`/orders/${o.id}/rating`, ratingPayload(f, card!)),
    onSuccess: (res) => { qc.setQueryData<OrderDetail>(['order', o.id], (prev) => (prev ? { ...prev, rating: res.data } : prev)); },
    onError: (e) => {
      if (e instanceof ApiError && e.status === 409) void qc.invalidateQueries({ queryKey: ['order', o.id] });
      setErr(e instanceof ApiError ? e.message : t('error.generic'));
    },
  });

  if (!card || mode === 'hidden') return null;

  if (mode === 'thanks' && card.given) {
    const low = card.given.follow_up ?? card.given.rating <= 2;
    return (
      <section ref={ref} tabIndex={-1} className="rounded-[28px] border border-line bg-paper p-6 outline-none" data-testid="rating-thanks" aria-labelledby="rate-h">
        <div className="flex items-start gap-3">
          {low ? <HeartHandshake size={28} className="shrink-0 text-brass" /> : <MessageSquareHeart size={28} className="shrink-0 text-brass" />}
          <div>
            <h2 id="rate-h" className="text-2xl">{t('rate.thanks')}</h2>
            <p className="mt-1 text-sm text-ink-soft">{low ? t('rate.thanks_low') : t('rate.thanks_text')}</p>
            <p className="mt-2 flex items-center gap-1 text-sm font-medium" aria-label={t('rate.you_gave', { n: card.given.rating })}>
              {[1, 2, 3, 4, 5].map((n) => <Star key={n} size={16} className={n <= card.given!.rating ? 'fill-brass text-brass' : 'text-line'} aria-hidden />)}
            </p>
          </div>
        </div>
        <ReviewList card={card} />
      </section>
    );
  }

  const driver = asksDriver(card);
  const set = (patch: Partial<RatingForm>) => { setErr(''); setF((x) => ({ ...x, ...patch })); };
  return (
    <section ref={ref} tabIndex={-1} className="rounded-[28px] border border-brass/40 bg-[linear-gradient(160deg,var(--brass-tint),var(--paper))] p-6 outline-none" data-testid="rating-card" aria-labelledby="rate-h">
      <h2 id="rate-h" className="text-3xl">{t('rate.title')}</h2>
      <p className="mt-1 text-sm text-ink-soft">{t('rate.subtitle')}</p>
      <form className="mt-5 space-y-5" onSubmit={(e) => { e.preventDefault(); if (canSubmit(f) && !send.isPending) send.mutate(); }}>
        {err && <Alert tone="danger">{err}</Alert>}
        <div className="space-y-3">
          <p className="text-sm font-semibold">{t('rate.order')}</p>
          <Stars value={f.rating} onChange={(n) => set({ rating: n })} label={t('rate.order')} />
          <Tags all={card.tags.order} stars={f.rating} chosen={f.tags} onToggle={(k) => set({ tags: toggleTag(f.tags, k) })} />
          {f.rating > 0 && <Textarea label={t('rate.comment')} value={f.comment} maxLength={COMMENT_MAX} onChange={(e) => set({ comment: e.target.value })} />}
        </div>
        {driver && f.rating > 0 && (
          <div className="space-y-3 border-t border-line pt-5">
            <p className="text-sm font-semibold">{t('rate.driver', { name: card.driver!.first_name })}</p>
            <Stars value={f.driverRating} onChange={(n) => set({ driverRating: n })} label={t('rate.driver', { name: card.driver!.first_name })} size={34} />
            <Tags all={card.tags.driver} stars={f.driverRating} chosen={f.driverTags} onToggle={(k) => set({ driverTags: toggleTag(f.driverTags, k) })} />
            {f.driverRating > 0 && <Textarea label={t('rate.driver_comment')} value={f.driverComment} maxLength={DRIVER_COMMENT_MAX} onChange={(e) => set({ driverComment: e.target.value })} />}
          </div>
        )}
        <div className="flex flex-wrap items-center gap-3">
          <Button type="submit" size="lg" disabled={!canSubmit(f)} loading={send.isPending}>{t('rate.send')}</Button>
          {!canSubmit(f) && <span className="text-sm text-muted">{t('rate.pick')}</span>}
        </div>
        {card.expires_at && <p className="text-xs text-muted">{t('rate.until', { d: date(card.expires_at, { dateStyle: 'medium', timeZone: 'Asia/Qatar' }) })}</p>}
      </form>
    </section>
  );
}
