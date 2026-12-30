import { UpsellStrip } from '../components/Upsell';
import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Check, ChevronDown, Heart, MapPin, MessageCircle, PackageCheck, Ruler, Share2, ShieldCheck, Truck, Wrench } from 'lucide-react';
import { ApiError, get, post } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useBranch } from '../lib/branch';
import { useCart } from '../lib/cart';
import { useI18n } from '../lib/i18n';
import { useToast } from '../lib/toast';
import { useWishlist } from '../lib/wishlist';
import { useDocTitle } from '../lib/hooks';
import { sanitizeHtml } from '../lib/sanitize';
import { cx, money } from '../lib/format';
import { parseMoney } from '../lib/deliveryFee';
import { productShareText, productShareUrl, whatsappShareHref } from '../lib/shareBasket';
import { useProductPromise } from '../lib/usePromise';
import type { Paged, ProductDetail, Review } from '../lib/types';
import { useAuthModal } from '../components/AuthModal';
import { Rail } from '../components/Rail';
import { ProductCard } from '../components/ProductCard';
import { Badge, Breadcrumbs, Button, EmptyState, Input, Pic, QtyStepper, Rating, Skeleton } from '../components/ui';
import { DealPriceTag, ProductPrice } from '../components/DealBits';
import { dealPriceFor } from '../lib/deals';
import { AttributePicker, useVariantPicker } from '../components/AttributePicker';
import { ExtraDeliveryNote } from '../components/ExtraDeliveryNote';
import { PromiseNote } from '../components/PromiseNote';
import { AssemblyChoice } from '../components/AssemblyChoice';
import { StockAlertButtons } from '../components/StockAlertButtons';
import { ReviewWindow } from '../components/windows';
import { KitsSection } from '../components/KitsSection';
import { CompanyPriceNote } from '../components/CompanyCheckout';
import { useProductBrandVisible } from '../lib/appConfig';

function Accordion({ title, children, open: o = false }: { title: string; children: React.ReactNode; open?: boolean }) {
  const [open, setOpen] = useState(o);
  return (
    <div className="border-b border-line">
      <button onClick={() => setOpen(!open)} aria-expanded={open} className="flex w-full items-center justify-between py-5 text-start font-display text-2xl">{title}<ChevronDown size={20} className={cx('transition-transform', open && 'rotate-180')} /></button>
      {open && <div className="fade pb-6 text-ink-soft">{children}</div>}
    </div>
  );
}

function Reviews({ product }: { product: ProductDetail }) {
  const { t, date, num } = useI18n();
  const { user } = useAuth();
  const authModal = useAuthModal();
  const [writing, setWriting] = useState(false);
  // A link from the "How is your ...?" message (`?review=1`) opens the review window at once (after sign-in when the visitor is signed out), then forgets the mark.
  const [sp, setSp] = useSearchParams();
  useEffect(() => {
    if (sp.get('review') !== '1') return;
    const next = new URLSearchParams(sp);
    next.delete('review');
    setSp(next, { replace: true });
    if (user) setWriting(true); else authModal.open({ reason: t('auth.reason_review'), onDone: () => setWriting(true) });
  }, []); // eslint-disable-line react-hooks/exhaustive-deps
  const list = useQuery({ queryKey: ['reviews', product.id], queryFn: async () => get<Paged<Review>>(`/products/${product.id}/reviews`, { per_page: 20 }) });
  return (
    <div>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-4">
          <span className="font-display text-6xl leading-none">{product.rating.count ? product.rating.average.toFixed(1) : '—'}</span>
          <div><Rating value={product.rating.average} size={18} /><p className="mt-1 text-sm text-muted">{t('reviews.count', { n: num(product.rating.count) })}</p></div>
        </div>
        <Button variant="outline" onClick={() => (user ? setWriting(true) : authModal.open({ reason: t('auth.reason_review') }))}>{t('reviews.write')}</Button>
      </div>
      <ReviewWindow open={writing} onClose={() => setWriting(false)} productId={product.id} productName={product.name} />
      {list.isLoading && <Skeleton className="h-24" />}
      {list.data?.data.length === 0 && <p className="rounded-2xl bg-sand/60 p-5 text-center text-muted">{t('reviews.none')}</p>}
      <ul className="divide-y divide-line">
        {list.data?.data.map((r) => (
          <li key={r.id} className="py-5">
            <div className="flex items-center justify-between"><Rating value={r.rating} /><span className="text-xs text-muted">{date(r.created_at, { dateStyle: 'medium' })}</span></div>
            {r.title && <p className="mt-2 font-semibold">{r.title}</p>}
            {r.body && <p className="mt-1 text-ink-soft">{r.body}</p>}
            <p className="mt-2 flex items-center gap-2 text-xs text-muted">{r.author}{r.verified_purchase && <Badge tone="success"><Check size={11} className="me-1" />{t('reviews.verified')}</Badge>}</p>
          </li>
        ))}
      </ul>
    </div>
  );
}

function Questions({ productId }: { productId: string }) {
  const { t } = useI18n();
  const { user } = useAuth();
  const authModal = useAuthModal();
  const toast = useToast();
  const [q, setQ] = useState('');
  const list = useQuery({ queryKey: ['questions', productId], queryFn: async () => (await get<{ data: { id: string; question: string; answer: string | null }[] }>(`/products/${productId}/questions`)).data });
  const ask = useMutation({
    mutationFn: () => post(`/products/${productId}/questions`, { question: q }),
    onSuccess: () => { toast.push(t('qa.thanks')); setQ(''); },
    onError: (e) => toast.push(e instanceof ApiError ? e.message : t('error.generic'), 'error'),
  });
  return (
    <div>
      <ul className="mb-6 space-y-5">
        {list.data?.map((x) => <li key={x.id}><p className="font-semibold">{x.question}</p>{x.answer && <p className="mt-1 border-s-2 border-brass ps-4 text-ink-soft">{x.answer}</p>}</li>)}
        {list.data?.length === 0 && <li className="text-muted">{t('qa.none')}</li>}
      </ul>
      <form onSubmit={(e) => { e.preventDefault(); if (!user) return authModal.open({ reason: t('auth.reason_review') }); ask.mutate(); }} className="flex flex-col gap-3 sm:flex-row sm:items-end">
        <Input className="flex-1" label={t('qa.ask')} value={q} onChange={(e) => setQ(e.target.value)} minLength={5} maxLength={1000} required />
        <Button type="submit" variant="outline" loading={ask.isPending}>{t('qa.send')}</Button>
      </form>
    </div>
  );
}

export default function Product() {
  const { slug = '' } = useParams();
  const { t, locale } = useI18n();
  const showBrand = useProductBrandVisible();
  const nav = useNavigate();
  const { branchId, branches } = useBranch();
  const cart = useCart();
  const wl = useWishlist();
  const toast = useToast();

  const q = useQuery({ queryKey: ['product', slug, branchId], queryFn: async () => (await get<{ data: ProductDetail }>(`/products/${slug}`, { branch_id: branchId })).data, retry: (n, e) => !(e instanceof ApiError && e.status === 404) && n < 2 });
  const p = q.data;
  useDocTitle(p?.seo.title ?? p?.name);

  const picker = useVariantPicker(p);
  const { variant } = picker;
  const [qty, setQty] = useState(1);
  const [img, setImg] = useState(0);
  const [adding, setAdding] = useState(false);
  useEffect(() => { setQty(1); setImg(0); }, [p?.id]);
  // Assembly and installation at the door (only a product with an assembly fee offers it): ticked before adding, chosen per cart line afterwards.
  const [assembly, setAssembly] = useState(false);
  useEffect(() => { setAssembly(false); }, [p?.id]);
  const assemblyFee = p ? parseMoney(p.assembly_fee, p.price.final.currency, (v, cur) => money(v, cur, locale)) : null;
  const assemblyOn = assemblyFee !== null && parseFloat(assemblyFee.amount) > 0;
  // When will I get it? The server's answer for this item at the customer's showroom, for delivery and for pickup (never blocks buying).
  const promiseFor = { productId: p?.id, variantId: variant?.id ?? null, qty, assembly: assembly && assemblyOn, branchId };
  const deliveryPromise = useProductPromise({ ...promiseFor, type: 'delivery' });
  const pickupPromise = useProductPromise({ ...promiseFor, type: 'pickup' });

  const avail = useQuery({ queryKey: ['availability', p?.id], enabled: !!p, queryFn: async () => (await get<{ data: { branches: { branch: { id: string; name: string; pickup_enabled: boolean; delivery_enabled: boolean }; variants: { variant_id: string; available_in_branch: boolean; in_stock: boolean; available: number }[] }[] } }>(`/products/${p!.id}/availability`)).data.branches });

  const images = useMemo(() => {
    if (!p) return [];
    const own = p.images.filter((i) => !i.variant_id || i.variant_id === variant?.id);
    return own.length ? own : p.images;
  }, [p, variant?.id]);

  // A variant with less stock (or fewer photos) than the previous choice must not keep an impossible quantity or picture.
  const stockMax = Math.max(1, Math.min(20, variant?.available_quantity || 20));
  useEffect(() => { setQty((n) => Math.min(n, stockMax)); }, [stockMax]);
  useEffect(() => { setImg((i) => (i < images.length ? i : 0)); }, [images.length]);

  if (q.isError) {
    const nf = q.error instanceof ApiError && q.error.status === 404;
    return <div className="wrap py-24"><EmptyState heading="h1" title={nf ? t('product.not_found') : t('error.title')} text={nf ? t('product.not_found_text') : t('error.generic')} action={<Button onClick={() => nav('/shop')}>{t('nav.shop')}</Button>} /></div>;
  }
  if (!p) {
    return <div className="wrap grid gap-10 py-10 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]"><Skeleton className="aspect-[4/5] rounded-[28px]" /><div className="space-y-4"><Skeleton className="h-4 w-1/4" /><Skeleton className="h-14 w-4/5" /><Skeleton className="h-8 w-1/3" /><Skeleton className="h-40" /></div></div>;
  }

  const price = variant?.price ?? p.price;
  const canBuy = !!variant && variant.in_stock && variant.available_in_branch && p.purchasable;
  const liked = wl.has(p.id);
  const low = canBuy && variant!.available_quantity > 0 && variant!.available_quantity <= 5;
  const productHref = productShareUrl(location.origin, p.slug); // the plain link: no query, nothing about the person sharing

  const add = async (buyNow = false) => {
    if (!variant) { toast.push(t('product.choose_options'), 'error'); return; }
    setAdding(true);
    try {
      // "Add to cart" opens the cart panel over this page; "Buy now" skips it and goes to checkout once the server has the item.
      await cart.add({ id: p.id, slug: p.slug, name: p.name, brand: p.brand, image: images[0]?.thumb_url ?? p.image?.thumb_url, assembly_fee: p.assembly_fee }, variant, qty, { open: !buyNow, assembly: assembly && assemblyOn });
      if (buyNow) { await cart.flush(); nav('/checkout'); }
    } catch { /* toast shown by cart */ } finally { setAdding(false); }
  };
  const share = async () => {
    try { if (navigator.share) await navigator.share({ title: p.name, url: productHref }); else { await navigator.clipboard.writeText(productHref); toast.push(t('product.link_copied')); } } catch { /* cancelled */ }
  };

  // While a deal is live the offer is the deal price, valid until the deal ends.
  const dp = p.deal ? dealPriceFor({ deal: p.deal, price }, variant) : null;
  const jsonLd = { '@context': 'https://schema.org', '@type': 'Product', name: p.name, sku: p.sku, brand: p.brand?.name, image: p.images.map((i) => i.url), description: p.short_description, offers: { '@type': 'Offer', priceCurrency: price.final.currency, price: dp ? dp.price.amount : price.final.amount, ...(dp?.block.ends_at ? { priceValidUntil: dp.block.ends_at } : {}), availability: canBuy ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', url: productHref } };

  return (
    <div className="wrap pb-28 pt-6 md:pt-8 lg:pb-12">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, '\\u003c') }} />
      <Breadcrumbs items={[{ to: '/', label: t('nav.home') }, { to: '/shop', label: t('nav.shop') }, ...(p.category ? [{ to: `/shop?category=${p.category.slug}`, label: p.category.name }] : []), { label: p.name }]} />

      <div className="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:gap-14">
        {/* Gallery */}
        <div className="lg:sticky lg:top-32 lg:self-start">
          <div className="group relative overflow-hidden rounded-[28px]">
            <Pic src={images[img]?.url} alt={images[img]?.alt ?? p.name} ratio="4/5" label={showBrand ? p.brand?.name : undefined} eager />
            <div className="absolute start-4 top-4 flex flex-col gap-1.5">{p.badges.slice(0, 2).map((b) => <Badge key={b} tone={b === 'new' ? 'ink' : 'brass'}>{t(`badge.${b}`)}</Badge>)}</div>
          </div>
          {images.length > 1 && (
            <ul className="mt-3 flex gap-3 overflow-x-auto pb-1" aria-label={t('product.gallery')}>
              {images.map((im, i) => <li key={im.url + i}><button onClick={() => setImg(i)} aria-label={t('a11y.photo_n', { n: i + 1, total: images.length })} aria-current={i === img} className={cx('block w-20 overflow-hidden rounded-2xl ring-offset-2 ring-offset-bg transition-all', i === img ? 'ring-2 ring-ink' : 'opacity-70 hover:opacity-100')}><Pic src={im.thumb_url} alt="" ratio="1/1" /></button></li>)}
            </ul>
          )}
        </div>

        {/* Buy box */}
        <div>
          {showBrand && p.brand && <Link to={`/shop?brand=${p.brand.id}`} className="eyebrow inline-flex min-h-11 items-center hover:text-ink">{p.brand.name}</Link>}
          <h1 className="mt-2 text-[clamp(34px,4.5vw,56px)] leading-[1.02]">{p.name}</h1>
          <div className="mt-3 flex flex-wrap items-center gap-4">{p.rating.count > 0 && <Rating value={p.rating.average} count={p.rating.count} />}<span className="text-xs text-muted">{t('product.sku')} <bdi>{variant?.sku ?? p.sku}</bdi></span></div>
          <div className="mt-5"><ProductPrice p={p} variant={variant} price={price} qty={qty} /></div>
          <CompanyPriceNote variantId={variant?.id} branchId={branchId} className="mt-3" />
          <ExtraDeliveryNote p={p} className="mt-3" />
          {p.short_description && <p className="mt-5 text-[16px] leading-relaxed text-ink-soft">{p.short_description}</p>}

          <AttributePicker p={p} picker={picker} />

          <div className="mt-7 min-h-6 text-sm" aria-live="polite">
            {!variant ? <span className="text-muted">{t('product.choose_options')}</span>
              : canBuy ? <span className="flex items-center gap-2 text-success"><Check size={16} />{low ? t('product.low_stock', { n: variant.available_quantity }) : t('product.in_stock')}</span>
              : <span className="text-danger">{t('product.out_of_stock')}</span>}
          </div>

          {assemblyOn && assemblyFee && <AssemblyChoice fee={assemblyFee} checked={assembly} onChange={setAssembly} className="mt-5" />}

          {canBuy && (deliveryPromise.data || pickupPromise.data || deliveryPromise.isLoading) && (
            <div className="mt-5 space-y-2" data-testid="product-promise">
              <PromiseNote promise={deliveryPromise.data} loading={deliveryPromise.isLoading} compact />
              <PromiseNote promise={pickupPromise.data} compact />
            </div>
          )}

          <div className="mt-5 flex flex-wrap items-center gap-3">
            <QtyStepper value={qty} onChange={setQty} max={stockMax} />
            <Button size="lg" className="min-w-0 flex-1" disabled={!canBuy} loading={adding} onClick={() => add(false)}>{t('product.add_to_cart')}</Button>
            <button onClick={() => wl.toggle(p.id)} aria-pressed={liked} aria-label={liked ? t('wishlist.remove') : t('wishlist.add')} className="flex h-[52px] w-[52px] items-center justify-center rounded-full border border-line bg-paper hover:border-primary"><Heart size={20} className={liked ? 'fill-danger text-danger' : ''} /></button>
          </div>
          <div className="mt-3 flex gap-3">
            <Button variant="brass" size="lg" block disabled={!canBuy} onClick={() => add(true)}>{t('product.buy_now')}</Button>
            <button onClick={share} aria-label={t('product.share')} className="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-full border border-line bg-paper hover:border-primary"><Share2 size={19} /></button>
          </div>
          <a href={whatsappShareHref(productShareText({ name: p.name, variantName: variant?.name || null, price: (dp ? dp.price : price.final).formatted }, { intro: t('share.product_intro'), price: t('share.price', { price: (dp ? dp.price : price.final).formatted }) }, productHref))}
            target="_blank" rel="noopener noreferrer" data-testid="share-whatsapp" className="mt-3 inline-flex min-h-11 items-center gap-2 rounded-full text-sm font-medium text-ink-soft hover:text-ink"><MessageCircle size={17} strokeWidth={1.7} aria-hidden="true" />{t('share.whatsapp')}</a>
          <StockAlertButtons variantId={variant?.id} canBuy={canBuy} className="mt-4" />

          {/* Fulfilment promises */}
          <ul className="mt-8 grid gap-3 rounded-3xl border border-line bg-paper p-5 text-sm">
            <li className="flex gap-3"><Truck size={20} strokeWidth={1.5} className="mt-0.5 shrink-0 text-brass" /><span><b className="font-semibold">{t('promise.delivery')}</b><br /><span className="text-muted">{p.is_oversized ? t('product.oversized') : t('promise.delivery_text')}</span></span></li>
            <li className="flex gap-3"><PackageCheck size={20} strokeWidth={1.5} className="mt-0.5 shrink-0 text-brass" /><span><b className="font-semibold">{t('promise.pickup')}</b><br /><span className="text-muted">{t('promise.pickup_text')}</span></span></li>
            {p.warranty && <li className="flex gap-3"><ShieldCheck size={20} strokeWidth={1.5} className="mt-0.5 shrink-0 text-brass" /><span><b className="font-semibold">{t('product.warranty', { m: p.warranty.duration_months })}</b>{p.warranty.provider && <><br /><span className="text-muted">{p.warranty.provider}</span></>}</span></li>}
            {p.assembly_service_available && <li className="flex gap-3"><Wrench size={20} strokeWidth={1.5} className="mt-0.5 shrink-0 text-brass" /><span><b className="font-semibold">{t('product.assembly')}</b><br /><span className="text-muted">{p.requires_assembly ? t('product.assembly_required') : t('product.assembly_optional')}</span></span></li>}
          </ul>

          {/* Showroom availability */}
          {avail.data && avail.data.length > 0 && (
            <div className="mt-6">
              <h2 className="mb-3 text-xl">{t('product.availability')}</h2>
              <ul className="divide-y divide-line rounded-3xl border border-line bg-paper">
                {avail.data.map((b) => {
                  const row = b.variants.find((x) => x.variant_id === variant?.id) ?? b.variants.find((x) => x.in_stock && x.available_in_branch);
                  const ok = !!row && row.available_in_branch && row.in_stock;
                  return (
                    <li key={b.branch.id} className="flex items-center justify-between gap-3 px-5 py-3.5 text-sm">
                      <span className="flex items-center gap-2.5"><MapPin size={16} className="text-brass" />{b.branch.name}</span>
                      <span className={cx('flex items-center gap-1.5 font-medium', ok ? 'text-success' : 'text-muted')}>{ok ? <><Check size={14} />{t('product.in_stock')}</> : t('product.unavailable_here')}</span>
                    </li>
                  );
                })}
              </ul>
              {!branchId && branches.length > 0 && <p className="mt-2 text-xs text-muted">{t('product.pick_showroom_hint')}</p>}
            </div>
          )}
        </div>
      </div>

      {/* Details */}
      <div className="mt-16 grid gap-x-16 lg:grid-cols-2">
        <div>
          <Accordion title={t('product.description')} open>
            {p.description ? <div className="prose-store" dangerouslySetInnerHTML={{ __html: sanitizeHtml(p.description) }} /> : <p>{p.short_description}</p>}
            {p.material && <p className="mt-3"><b className="text-ink">{t('product.material')}:</b> {p.material}</p>}
          </Accordion>
          {p.specifications.length > 0 && (
            <Accordion title={t('product.specs')}>
              <dl className="divide-y divide-line">{p.specifications.map((s) => <div key={s.label} className="flex justify-between gap-6 py-2.5 text-sm"><dt className="text-muted">{s.label}</dt><dd className="text-end font-medium text-ink">{s.value}</dd></div>)}</dl>
            </Accordion>
          )}
        </div>
        <div>
          {(p.dimensions || p.weight) && (
            <Accordion title={t('product.dimensions')}>
              <div className="flex items-start gap-3 text-sm"><Ruler size={20} className="mt-0.5 text-brass" /><div className="space-y-1">
                {p.dimensions && <p>{t('product.dim_line', { l: p.dimensions.length, w: p.dimensions.width, h: p.dimensions.height, u: p.dimensions.unit })}</p>}
                {p.weight && <p>{t('product.weight')}: {p.weight.value} {p.weight.unit}</p>}
              </div></div>
            </Accordion>
          )}
          {p.warranty?.terms && <Accordion title={t('product.warranty_title')}><p>{p.warranty.terms}</p></Accordion>}
          <Accordion title={t('qa.title')}><Questions productId={p.id} /></Accordion>
        </div>
      </div>

      <KitsSection where={{ productId: p.id }} title={t('kits.product_title')} className="mt-16" />

      <section className="mt-16" aria-labelledby="rev"><h2 id="rev" className="mb-6 text-4xl">{t('reviews.title_section')}</h2><Reviews product={p} /></section>

      <UpsellStrip id="set-upsell" title={t('upsell.set')} items={p.upsell ?? []} />

      {p.related.length > 0 && (
        <section className="mt-20">
          <h2 className="mb-8 text-4xl">{t('product.related')}</h2>
          <Rail>{p.related.map((r) => <ProductCard key={r.id} p={r} />)}</Rail>
        </section>
      )}

      {/* Mobile sticky bar */}
      <div className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-bg/95 px-4 py-3 pb-[max(12px,env(safe-area-inset-bottom))] backdrop-blur lg:hidden">
        <div className="flex items-center gap-3">
          <div className="min-w-0"><p className="truncate text-[13px] text-muted">{p.name}</p><DealPriceTag p={p} variant={variant} price={price} size="sm" /></div>
          <Button className="ms-auto shrink-0" disabled={!canBuy} loading={adding} onClick={() => add(false)}>{t('product.add_to_cart')}</Button>
        </div>
      </div>
    </div>
  );
}
