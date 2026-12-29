import { Link } from 'react-router-dom';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { useKits } from '../lib/kits';
import { KitCard } from './KitCard';
import { Rail } from './Rail';
import { Skeleton } from './ui';

/** A rail of ready-made kits (home page, a category, a product's page). Draws nothing when there are none, so it never leaves a hole. */
export function KitsSection({ where, title, className = 'wrap fx-sec' }: { where: { home?: boolean; category?: string | null; productId?: string | null }; title?: string; className?: string }) {
  const { t, dir } = useI18n();
  const q = useKits({ ...where, limit: 12 });
  const Arrow = dir === 'rtl' ? ArrowLeft : ArrowRight;
  if (q.isLoading) return <section className={className} aria-busy="true"><Skeleton className="mb-6 h-9 w-64" /><Skeleton className="h-72 rounded-3xl" /></section>;
  const kits = q.data ?? [];
  if (!kits.length) return null;
  return (
    <section className={className} aria-labelledby="kits-h" data-testid="kits-section">
      <div className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div><p className="eyebrow mb-2">{t('kits.eyebrow')}</p><h2 id="kits-h" className="text-[clamp(24px,3.2vw,36px)] leading-[1.1]">{title ?? t('kits.title')}</h2></div>
        <Link to="/kits" className="group inline-flex min-h-11 items-center gap-1.5 text-[14px] font-semibold text-brass-deep hover:underline">{t('kits.all')}<Arrow size={16} /></Link>
      </div>
      <Rail>{kits.map((k) => <KitCard key={k.id} k={k} />)}</Rail>
    </section>
  );
}
