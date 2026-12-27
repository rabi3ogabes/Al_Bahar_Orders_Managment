// Partner statistics page: password unlock, one business day of orders (table / grid), order drawer with items,
// fees, SADAD and the recorded route, and the live driver map with route replay (the shared map kit, loaded on demand).
// Plain DOM code: no framework on this public page.
import { createLiveToasts } from './live-toasts.js';
import { bootMap } from './maps/boot.js';
import { textFor } from './maps/text.js';

const body = document.body;
const TOKEN = body.dataset.token;
const BASE = `/partner/${TOKEN}`;
const csrf = document.querySelector('meta[name=csrf-token]')?.content ?? '';

const T = {
  en: {
    lock_title: 'Partner statistics', lock_hint: 'Enter the password you were given.', password: 'Password', open: 'Open statistics',
    wrong: 'That password is not right. Try again.', too_many: 'Too many attempts. Please wait a few minutes.', title: 'Partner statistics', live: 'Live', today: 'Today', table: 'Table', grid: 'Grid', signout: 'Lock',
    drivers_live: 'Drivers, live', orders: 'Orders', items: 'Items', items_col: 'Items / total', paid: 'Paid', delivery: 'Delivery fees', sadad_fee: 'SADAD fees', net: 'Net', subtotal: 'Items total', discount: 'Discount', service: 'Service fee', tax: 'Tax', grand: 'Order total',
    number: 'Order', time: 'Time', customer: 'Customer', status: 'Status', sadad_txn: 'SADAD transaction / status', sadad_status: 'SADAD status', method: 'Payment', kind: 'Type', cod: 'Cash on delivery', sadad: 'SADAD', pay_at_pickup: 'Pay at pickup', t_delivery: 'Delivery', t_pickup: 'Pickup', none: '—', empty: 'No orders on this day.', empty_hint: 'Pick another date to see its orders.',
    items_n: (n) => `${n} item${n === 1 ? '' : 's'}`, qty: 'Qty', unit: 'Unit price', line: 'Total', cancelled: 'cancelled', close: 'Close', order_items: 'Items', fees: 'Money', route: 'Route history', no_route: 'No route recorded for this order.', transactions: 'SADAD transactions',
    driver: 'Driver', assigned: 'Assigned', picked: 'Picked up', delivered: 'Delivered', no_driver: 'No driver yet', estimate: 'SADAD fee rate is not set yet, so the fee shows 0. Set it in Settings → Integrations.', updated: 'Updated', no_drivers: 'No drivers on duty.', idle: 'Free', job: (n) => `Order ${n}`,
    toast_new_order: 'New order', toast_status_update: 'Order update', toast_view: 'View', toast_close: 'Close', toast_sound_on: 'Turn chime on', toast_sound_off: 'Turn chime off', toast_mute: 'Mute live notifications', toast_unmute: 'Show live notifications', toast_more: '+:n more', toast_controls: 'Live notifications', toast_by: 'for :name',
    status_pending_payment: 'Awaiting payment', status_confirmed: 'Confirmed', status_processing: 'Processing', status_partially_fulfilled: 'Partially fulfilled', status_ready_for_pickup: 'Ready for pickup', status_out_for_delivery: 'Out for delivery', status_completed: 'Completed', status_cancellation_requested: 'Cancellation requested', status_cancelled: 'Cancelled', status_partially_cancelled: 'Partially cancelled', status_returned: 'Returned',
    net_note: 'Net = paid − SADAD fee − delivery fee', fee_estimated: 'estimated', load_error: 'Could not load. Retrying…', copied: 'Copied',
    map_live: 'Live', map_history: 'History', map_history_title: 'Route history', map_view: 'Map view', map_toggle: 'Show or hide the map', km: 'km', min: 'min', stops: 'stops',
  },
  ar: {
    lock_title: 'إحصائيات الشركاء', lock_hint: 'أدخل كلمة المرور التي تم تزويدك بها.', password: 'كلمة المرور', open: 'فتح الإحصائيات',
    wrong: 'كلمة المرور غير صحيحة. حاول مرة أخرى.', too_many: 'محاولات كثيرة. يرجى الانتظار بضع دقائق.', title: 'إحصائيات الشركاء', live: 'مباشر', today: 'اليوم', table: 'جدول', grid: 'بطاقات', signout: 'قفل',
    drivers_live: 'السائقون مباشرة', orders: 'الطلبات', items: 'القطع', items_col: 'القطع / المجموع', paid: 'المدفوع', delivery: 'رسوم التوصيل', sadad_fee: 'رسوم سداد', net: 'الصافي', subtotal: 'مجموع المنتجات', discount: 'الخصم', service: 'رسوم الخدمة', tax: 'الضريبة', grand: 'إجمالي الطلب',
    number: 'الطلب', time: 'الوقت', customer: 'العميل', status: 'الحالة', sadad_txn: 'معاملة سداد / الحالة', sadad_status: 'حالة سداد', method: 'الدفع', kind: 'النوع', cod: 'الدفع عند الاستلام', sadad: 'سداد', pay_at_pickup: 'الدفع عند الاستلام من الفرع', t_delivery: 'توصيل', t_pickup: 'استلام من الفرع', none: '—', empty: 'لا توجد طلبات في هذا اليوم.', empty_hint: 'اختر تاريخاً آخر لعرض طلباته.',
    items_n: (n) => `${n} قطعة`, qty: 'الكمية', unit: 'سعر الوحدة', line: 'الإجمالي', cancelled: 'ملغاة', close: 'إغلاق', order_items: 'المنتجات', fees: 'المبالغ', route: 'سجل المسار', no_route: 'لا يوجد مسار مسجل لهذا الطلب.', transactions: 'معاملات سداد',
    driver: 'السائق', assigned: 'تم التعيين', picked: 'تم الاستلام', delivered: 'تم التسليم', no_driver: 'لا يوجد سائق بعد', estimate: 'نسبة رسوم سداد غير محددة بعد، لذلك تظهر الرسوم صفر. حددها من الإعدادات ← التكاملات.', updated: 'آخر تحديث', no_drivers: 'لا يوجد سائقون في الدوام.', idle: 'متاح', job: (n) => `الطلب ${n}`,
    toast_new_order: 'طلب جديد', toast_status_update: 'تحديث الطلب', toast_view: 'عرض', toast_close: 'إغلاق', toast_sound_on: 'تشغيل النغمة', toast_sound_off: 'إيقاف النغمة', toast_mute: 'كتم الإشعارات المباشرة', toast_unmute: 'إظهار الإشعارات المباشرة', toast_more: '+:n أخرى', toast_controls: 'الإشعارات المباشرة', toast_by: 'لـ :name',
    status_pending_payment: 'بانتظار الدفع', status_confirmed: 'مؤكد', status_processing: 'قيد التجهيز', status_partially_fulfilled: 'مكتمل جزئياً', status_ready_for_pickup: 'جاهز للاستلام', status_out_for_delivery: 'خرج للتوصيل', status_completed: 'مكتمل', status_cancellation_requested: 'طلب إلغاء', status_cancelled: 'ملغي', status_partially_cancelled: 'ملغي جزئياً', status_returned: 'مرتجع',
    net_note: 'الصافي = المدفوع − رسوم سداد − رسوم التوصيل', fee_estimated: 'تقديرية', load_error: 'تعذر التحميل. نعيد المحاولة…', copied: 'تم النسخ',
    map_live: 'مباشر', map_history: 'السجل', map_history_title: 'سجل المسارات', map_view: 'عرض الخريطة', map_toggle: 'إظهار الخريطة أو إخفاؤها', km: 'كم', min: 'دقيقة', stops: 'توقفات',
  },
};
let lang = (() => { try { return localStorage.getItem('partner_lang') === 'ar' ? 'ar' : 'en'; } catch { return 'en'; } })();
const t = (k, ...a) => { const v = T[lang][k] ?? T.en[k] ?? k; return typeof v === 'function' ? v(...a) : v; };
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const money = (v) => (v === null || v === undefined || v === '' ? t('none') : `QAR ${Number(v).toLocaleString(lang === 'ar' ? 'ar-QA' : 'en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);
const fmtTime = (iso) => (iso ? new Date(iso).toLocaleTimeString(lang === 'ar' ? 'ar-QA' : 'en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Qatar' }) : t('none'));
const fmtDateTime = (iso) => (iso ? new Date(iso).toLocaleString(lang === 'ar' ? 'ar-QA' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Qatar' }) : t('none'));
const label = (s) => String(s ?? '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

const api = async (path, opts = {}) => {
  const r = await fetch(`${BASE}${path}`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, ...opts });
  if (r.status === 401 || r.status === 419) { location.reload(); throw new Error('locked'); }
  return r;
};

const applyLang = () => {
  document.documentElement.lang = lang; document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
  document.querySelectorAll('[data-i18n]').forEach((el) => { el.textContent = t(el.dataset.i18n); });
  document.querySelectorAll('[data-i18n-label]').forEach((el) => { el.setAttribute('aria-label', t(el.dataset.i18nLabel)); });
  document.querySelectorAll('#lang').forEach((el) => { el.textContent = lang === 'ar' ? 'English' : 'العربية'; });
};
const toggleLang = (after) => { lang = lang === 'ar' ? 'en' : 'ar'; try { localStorage.setItem('partner_lang', lang); } catch {} applyLang(); after?.(); };

/* ───────────── Lock screen ───────────── */
const unlock = document.getElementById('unlock');
if (unlock) {
  applyLang();
  document.getElementById('lang').addEventListener('click', () => toggleLang());
  const err = document.getElementById('pw-err'); const go = document.getElementById('go');
  unlock.addEventListener('submit', async (e) => {
    e.preventDefault(); err.classList.add('hidden'); go.disabled = true;
    try {
      const r = await api('/unlock', { method: 'POST', body: JSON.stringify({ password: unlock.password.value }) });
      if (r.ok) { location.reload(); return; }
      err.textContent = r.status === 429 ? t('too_many') : t('wrong'); err.classList.remove('hidden'); unlock.password.select();
    } catch { /* reloaded */ } finally { go.disabled = false; }
  });
}

/* ───────────── Dashboard ───────────── */
const app = document.getElementById('app');
if (app) {
  const state = { date: body.dataset.today, view: (() => { try { return localStorage.getItem('partner_view') || 'table'; } catch { return 'table'; } })(), day: null, open: null, lastFocus: null };
  const $ = (id) => document.getElementById(id);
  const dateInput = $('date');
  const shift = (d, n) => { const x = new Date(`${d}T12:00:00Z`); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };

  const kpi = (labelKey, value, tone = '') => `<div class="card p-4"><p class="text-xs font-medium uppercase tracking-wide text-ink-500">${t(labelKey)}</p><p class="mt-1 font-display text-2xl font-semibold ${tone}">${value}</p></div>`;
  const renderKpis = () => {
    const x = state.day?.totals; if (!x) { $('kpis').innerHTML = Array.from({ length: 6 }, () => '<div class="card h-[76px] animate-pulse"></div>').join(''); return; }
    $('kpis').innerHTML = kpi('orders', x.orders) + kpi('items', x.items) + kpi('paid', money(x.paid)) + kpi('delivery', money(x.delivery_fee)) + kpi('sadad_fee', money(x.sadad_fee)) + kpi('net', money(x.net), 'text-emerald-700 dark:text-emerald-400');
  };

  const pill = (s, wrap = false) => {
    const good = ['paid', 'completed', 'delivered', 'captured'].includes(s); const bad = ['failed', 'cancelled', 'expired', 'refunded'].includes(s);
    const cls = good ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : bad ? 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300' : 'bg-sand-100 text-ink-600 dark:bg-ink-700 dark:text-ink-200';
    return s ? `<span class="inline-flex ${wrap ? 'break-words text-center leading-tight' : 'whitespace-nowrap'} rounded-full px-2.5 py-0.5 text-xs font-medium ${cls}">${esc(label(s))}</span>` : t('none');
  };

  // Payment kind and delivery/pickup, always in both languages (English line, Arabic line).
  const BI = { cod: ['Cash on delivery', 'الدفع عند الاستلام'], sadad: ['SADAD', 'سداد'], pay_at_pickup: ['Pay at pickup', 'الدفع عند الاستلام من الفرع'], delivery: ['Delivery', 'توصيل'], pickup: ['Pickup', 'استلام من الفرع'] };
  const TONE = { cod: 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30', sadad: 'bg-sky-50 text-sky-800 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-200 dark:ring-sky-500/30', pay_at_pickup: 'bg-violet-50 text-violet-800 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-200 dark:ring-violet-500/30', delivery: 'bg-sand-100 text-ink-700 ring-sand-200 dark:bg-ink-800 dark:text-sand-100 dark:ring-ink-700', pickup: 'bg-emerald-50 text-emerald-800 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-200 dark:ring-emerald-500/30' };
  const biChip = (k) => { const b = BI[k]; return b ? `<span class="inline-flex flex-col rounded-xl px-2.5 py-1 text-xs font-medium leading-tight ring-1 ring-inset ${TONE[k]}"><span dir="ltr">${b[0]}</span><span dir="rtl" lang="ar" class="opacity-80">${b[1]}</span></span>` : t('none'); };
  const kindCell = (o) => `<div class="flex flex-col items-start gap-1">${biChip(o.payment_method)}${biChip(o.fulfillment_type)}</div>`;

  const renderOrders = () => {
    const box = $('orders'); const d = state.day;
    if (!d) { box.innerHTML = '<div class="card h-64 animate-pulse"></div>'; return; }
    if (!d.orders.length) { box.innerHTML = `<div class="card grid place-items-center px-6 py-16 text-center"><p class="font-display text-xl font-semibold">${t('empty')}</p><p class="mt-1 text-sm text-ink-500">${t('empty_hint')}</p></div>`; return; }
    const note = d.sadad_fee_configured ? '' : `<p class="mb-3 rounded-xl bg-amber-50 px-4 py-2.5 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">${t('estimate')}</p>`;
    const cards = `<div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">${d.orders.map((o) => `
        <button type="button" data-order="${o.id}" class="card block w-full p-4 text-start transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:ring-2 focus-visible:ring-brass-500">
          <div class="flex items-start justify-between gap-2"><div><p class="font-display text-lg font-semibold">${esc(o.number)}</p><p class="text-xs text-ink-500">${fmtTime(o.placed_at)} · ${esc(o.customer ?? t('customer'))}</p></div>${pill(o.status)}</div>
          <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink-600 dark:text-ink-300"><span>${t('items_n', o.item_count)}</span>${biChip(o.payment_method)}${biChip(o.fulfillment_type)}</div>
          <dl class="mt-3 grid grid-cols-3 gap-2 text-xs"><div><dt class="text-ink-500">${t('paid')}</dt><dd class="font-semibold">${money(o.paid)}</dd></div><div><dt class="text-ink-500">${t('delivery')}</dt><dd class="font-semibold">${money(o.delivery_fee)}</dd></div><div><dt class="text-ink-500">${t('net')}</dt><dd class="font-semibold text-emerald-700 dark:text-emerald-400">${money(o.net)}</dd></div></dl>
          ${o.sadad.reference ? `<p class="mt-3 truncate text-xs text-ink-500" dir="ltr">SADAD ${esc(o.sadad.reference)} · ${esc(label(o.sadad.status))}</p>` : ''}
        </button>`).join('')}</div>`;
    if (state.view === 'grid') { box.innerHTML = note + cards; return; }
    // Table: fits the page width (no scroll bar). Related values share a cell; on screens narrower than a laptop the cards take over.
    const cols = [['number', 9], ['customer', 11], ['kind', 14], ['items_col', 9], ['delivery', 8], ['paid', 9], ['sadad_txn', 13], ['sadad_fee', 8], ['net', 9], ['status', 10]];
    const sub = (v) => `<span class="block text-xs text-ink-500">${v}</span>`;
    box.innerHTML = note + `<div class="hidden lg:block"><div class="card overflow-hidden"><table class="w-full table-fixed text-[13px] leading-snug"><colgroup>${cols.map(([, w]) => `<col style="width:${w}%">`).join('')}</colgroup>
      <thead class="bg-sand-50 text-[11px] uppercase tracking-wide text-ink-500 dark:bg-ink-800"><tr>${cols.map(([k]) => `<th scope="col" class="px-2.5 py-3 text-start font-medium">${t(k)}</th>`).join('')}</tr></thead>
      <tbody class="divide-y divide-sand-100 dark:divide-ink-700">${d.orders.map((o) => `<tr data-order="${o.id}" tabindex="0" role="button" class="cursor-pointer align-top hover:bg-sand-50 focus-visible:bg-sand-50 dark:hover:bg-ink-800">
        <td class="px-2.5 py-3"><span class="block font-semibold">${esc(o.number)}</span>${sub(fmtTime(o.placed_at))}</td>
        <td class="break-words px-2.5 py-3">${esc(o.customer ?? t('customer'))}</td>
        <td class="px-2.5 py-3">${kindCell(o)}</td>
        <td class="px-2.5 py-3"><span class="block font-medium">${o.item_count}</span>${sub(money(o.subtotal))}</td>
        <td class="px-2.5 py-3">${money(o.delivery_fee)}</td>
        <td class="px-2.5 py-3 font-medium">${money(o.paid)}</td>
        <td class="px-2.5 py-3"><span class="block break-all" dir="ltr">${o.sadad.reference ? esc(o.sadad.reference) : t('none')}</span><span class="mt-1 block">${pill(o.sadad.status, true)}</span></td>
        <td class="px-2.5 py-3">${money(o.sadad.fee)}${o.sadad.fee_source === 'estimate' ? `<span class="mt-0.5 block text-[11px] text-ink-500">${t('fee_estimated')}</span>` : ''}</td>
        <td class="px-2.5 py-3 font-semibold text-emerald-700 dark:text-emerald-400">${money(o.net)}</td>
        <td class="px-2.5 py-3">${pill(o.status, true)}</td></tr>`).join('')}</tbody></table></div></div><div class="lg:hidden">${cards}</div>`;
  };
  const setView = (v) => { state.view = v; try { localStorage.setItem('partner_view', v); } catch {}
    $('v-table').setAttribute('aria-pressed', v === 'table'); $('v-grid').setAttribute('aria-pressed', v === 'grid');
    [['v-table', 'table'], ['v-grid', 'grid']].forEach(([id, k]) => { $(id).className = `h-11 px-3.5 text-sm ${v === k ? 'bg-ink-900 text-ivory dark:bg-brass-500 dark:text-ink-950' : 'bg-white dark:bg-ink-800'}`; });
    renderOrders(); };

  let loading = false;
  const loadDay = async (silent = false) => {
    if (loading) return; loading = true; if (!silent) { state.day = null; renderKpis(); renderOrders(); }
    try { const r = await api(`/data?date=${state.date}`); state.day = (await r.json()).data; $('updated').textContent = `${t('updated')} ${new Date().toLocaleTimeString(lang === 'ar' ? 'ar-QA' : 'en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`; renderKpis(); renderOrders(); }
    catch (e) { if (e.message !== 'locked') toast(t('load_error')); } finally { loading = false; }
  };
  const setDate = (d) => { state.date = d; dateInput.value = d; loadDay(); if (mapState.mode === 'history' && mapState.open) loadRoutes(); };

  /* Drawer */
  const drawer = $('drawer'); const scrim = $('scrim');
  const MD = window.matchMedia('(min-width: 768px)');
  const closedCls = () => (MD.matches ? ['md:ltr:translate-x-full', 'md:rtl:-translate-x-full'] : ['translate-y-full']);
  let routeCtl = null;

  const row = (k, v, strong = false) => `<div class="flex justify-between gap-4 py-1.5 ${strong ? 'border-t border-sand-200 pt-2.5 font-semibold dark:border-ink-700' : ''}"><dt class="text-ink-500">${k}</dt><dd>${v}</dd></div>`;
  const drawerHtml = (o) => {
    const del = o.deliveries ?? [];
    return `<header class="flex items-start justify-between gap-3 border-b border-sand-200 px-5 py-4 dark:border-ink-700"><div><p class="text-xs uppercase tracking-wide text-ink-500">${t('number')}</p><h2 id="drawer-title" class="font-display text-2xl font-semibold">${esc(o.number)}</h2><p class="mt-1 text-sm text-ink-500">${fmtDateTime(o.placed_at)} · ${esc(o.customer ?? t('customer'))} ${o.phone ? `· <span dir="ltr">${esc(o.phone)}</span>` : ''}</p></div>
      <button id="d-close" class="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-sand-100 dark:hover:bg-ink-800" aria-label="${t('close')}">✕</button></header>
      <div class="flex-1 space-y-6 overflow-y-auto overscroll-contain px-5 py-5">
        <div class="flex flex-wrap gap-2">${pill(o.status)}${pill(o.payment_status)}<span class="text-sm text-ink-500">${esc(label(o.payment_method))}</span></div>
        <section><h3 class="mb-2 font-display text-lg font-semibold">${t('order_items')} <span class="text-sm font-normal text-ink-500">(${t('items_n', o.item_count)})</span></h3>
          <div class="overflow-x-auto rounded-xl border border-sand-200 dark:border-ink-700"><table class="w-full text-sm"><thead class="bg-sand-50 text-xs text-ink-500 dark:bg-ink-800"><tr><th class="px-3 py-2 text-start font-medium"></th><th class="px-3 py-2 text-start font-medium">${t('qty')}</th><th class="px-3 py-2 text-start font-medium">${t('unit')}</th><th class="px-3 py-2 text-start font-medium">${t('line')}</th></tr></thead>
          <tbody class="divide-y divide-sand-100 dark:divide-ink-700">${o.items.map((i) => `<tr><td class="px-3 py-2"><p class="font-medium">${esc(lang === 'ar' ? i.name_ar || i.name : i.name)}</p><p class="text-xs text-ink-500" dir="ltr">${esc(i.sku)}${i.variant ? ' · ' + esc(i.variant) : ''}</p></td><td class="px-3 py-2">${i.quantity}${i.cancelled ? ` <span class="text-xs text-red-600">(${i.cancelled} ${t('cancelled')})</span>` : ''}</td><td class="px-3 py-2">${money(i.unit_price)}</td><td class="px-3 py-2 font-medium">${money(i.line_total)}</td></tr>`).join('')}</tbody></table></div></section>
        <section><h3 class="mb-2 font-display text-lg font-semibold">${t('fees')}</h3><dl class="rounded-xl border border-sand-200 px-4 py-2 text-sm dark:border-ink-700">
          ${row(t('subtotal'), money(o.subtotal))}${Number(o.discount) ? row(t('discount'), '− ' + money(o.discount)) : ''}${row(t('delivery'), money(o.delivery_fee))}${Number(o.service_fee) ? row(t('service'), money(o.service_fee)) : ''}${Number(o.tax) ? row(t('tax'), money(o.tax)) : ''}
          ${row(t('grand'), money(o.grand_total), true)}${row(t('paid'), money(o.paid))}${row(t('sadad_fee'), '− ' + money(o.sadad_fee))}${row(t('delivery'), '− ' + money(o.delivery_fee))}${row(t('net'), `<span class="text-emerald-700 dark:text-emerald-400">${money(o.net)}</span>`, true)}</dl><p class="mt-1.5 text-xs text-ink-500">${t('net_note')}</p></section>
        ${o.sadad.reference || o.transactions.length ? `<section><h3 class="mb-2 font-display text-lg font-semibold">${t('transactions')}</h3><div class="mb-2 text-sm"><span class="text-ink-500">${t('sadad_txn')}:</span> <span dir="ltr" class="font-medium">${esc(o.sadad.reference ?? t('none'))}</span> ${pill(o.sadad.status)}</div>
          <ul class="divide-y divide-sand-100 rounded-xl border border-sand-200 text-sm dark:divide-ink-700 dark:border-ink-700">${o.transactions.map((x) => `<li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2"><span>${esc(label(x.type))} · ${pill(x.status)}</span><span class="text-xs text-ink-500">${money(x.amount)} · ${fmtDateTime(x.at)}</span></li>`).join('')}</ul></section>` : ''}
        <section><h3 class="mb-2 font-display text-lg font-semibold">${t('route')}</h3>
          ${del.length ? del.map((d) => `<div class="mb-3 rounded-xl border border-sand-200 p-3 text-sm dark:border-ink-700"><div class="flex flex-wrap items-center justify-between gap-2"><span class="font-medium">${t('driver')}: ${esc(d.driver ?? t('no_driver'))}</span>${pill(d.status)}</div>
            <p class="mt-1 text-xs text-ink-500">${t('assigned')} ${fmtTime(d.assigned_at)} · ${t('picked')} ${fmtTime(d.picked_up_at)} · ${t('delivered')} ${fmtTime(d.delivered_at)}</p></div>`).join('') : `<p class="text-sm text-ink-500">${t('no_driver')}</p>`}
          <div id="route-map" class="h-72 w-full overflow-hidden rounded-xl bg-sand-100 dark:bg-ink-800"></div>${routeSummary(del)}</section>
      </div>`;
  };
  /** "12.4 km · 32 min · 2 stops" for the recorded trips of an order (server totals, not the thinned line). */
  const routeSummary = (deliveries) => {
    const m = deliveries.reduce((x, d) => x + (d.distance_m || 0), 0); const secs = deliveries.reduce((x, d) => x + (d.duration_s || 0), 0); const stops = deliveries.reduce((x, d) => x + (d.stops?.length || 0), 0);
    if (!m) return '';
    const nf = new Intl.NumberFormat(lang === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { maximumFractionDigits: 1 });
    return `<p class="mt-2 text-xs text-ink-500">${[`${nf.format(m / 1000)} ${t('km')}`, secs ? `${nf.format(Math.max(1, Math.round(secs / 60)))} ${t('min')}` : '', stops ? `${nf.format(stops)} ${t('stops')}` : ''].filter(Boolean).join(' · ')}</p>`;
  };
  const drawRoute = (o) => {
    const host = $('route-map'); if (!host) return;
    bootMap(host, (kit) => {
      if (state.open !== o.id || !host.isConnected) return;
      routeCtl = kit.createRouteCard({ host, config: mapConfig, text: textFor(lang), lang, routes: (o.deliveries ?? []).map((d) => ({ points: d.route, stops: d.stops })), destination: o.destination, origin: null, driver: null });
    });
  };
  const openOrder = async (id, fromPop = false) => {
    state.lastFocus = document.activeElement; state.open = id;
    drawer.innerHTML = '<div class="p-8"><div class="h-8 w-40 animate-pulse rounded bg-sand-100 dark:bg-ink-800"></div></div>';
    drawer.classList.remove('hidden'); drawer.classList.add('flex'); scrim.classList.remove('hidden'); document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => closedCls().forEach((c) => drawer.classList.remove(c)));
    if (!fromPop) history.pushState({ order: id }, '');
    try {
      const r = await api(`/orders/${id}`); if (!r.ok) throw new Error('x'); const o = (await r.json()).data;
      if (state.open !== id) return;
      drawer.innerHTML = drawerHtml(o); $('d-close').addEventListener('click', () => closeOrder()); $('d-close').focus(); drawRoute(o);
    } catch (e) { if (e.message !== 'locked') { drawer.innerHTML = `<div class="p-8 text-sm">${t('load_error')}</div>`; } }
  };
  const closeOrder = (fromPop = false) => {
    if (!state.open) return; state.open = null; closedCls().forEach((c) => drawer.classList.add(c)); scrim.classList.add('hidden'); document.body.style.overflow = '';
    setTimeout(() => { if (!state.open) { drawer.classList.add('hidden'); drawer.classList.remove('flex'); routeCtl?.destroy(); routeCtl = null; } }, 300);
    if (!fromPop && history.state?.order) history.back();
    state.lastFocus?.focus?.();
  };
  window.addEventListener('popstate', () => { if (state.open) closeOrder(true); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && state.open) closeOrder(); });
  scrim.addEventListener('click', () => closeOrder());
  $('orders').addEventListener('click', (e) => { const r = e.target.closest('[data-order]'); if (r) openOrder(r.dataset.order); });
  $('orders').addEventListener('keydown', (e) => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-order]')) { e.preventDefault(); openOrder(e.target.dataset.order); } });

  /* Map: live drivers and route replay. One shared map kit; Leaflet loads when the card is first shown. */
  const mapHost = $('map-host');
  const readJson = (id, fallback) => { try { return JSON.parse($(id).textContent); } catch { return fallback; } };
  const mapConfig = readJson('map-config', null);
  const branchPins = readJson('map-branches', []);
  const mapState = { mode: 'live', kit: null, ctl: null, open: (() => { try { return localStorage.getItem('partner_map_open') !== '0'; } catch { return true; } })() };
  const pins = () => branchPins.map((b) => ({ id: b.id, name: lang === 'ar' ? b.name_ar : b.name_en, lat: b.lat, lng: b.lng }));
  const orderIdByNumber = (n) => state.day?.orders.find((o) => o.number === n)?.id ?? null;

  const pullFleet = async () => {
    const r = await api('/fleet'); if (!r.ok) throw new Error('fleet');
    const d = (await r.json()).data;
    $('fleet-count').textContent = d.drivers.length ? String(d.drivers.length) : '';
    if (mapState.mode === 'live') mapState.ctl?.update?.(d.drivers, pins(), { serverTime: Date.parse(d.at) || null });
  };
  const toTrack = (x) => ({ id: x.id, label: [x.driver ?? t('driver'), x.order_number].filter(Boolean).join(' · '), sub: x.duration_s ? `${Math.max(1, Math.round(x.duration_s / 60))} ${t('min')}` : '', points: x.route, stops: x.stops });
  const loadRoutes = async () => {
    const ctl = mapState.ctl; const date = state.date; if (!ctl?.setTracks) return;
    ctl.setLoading(true);
    try {
      const r = await api(`/routes?date=${date}`); if (!r.ok) throw new Error('routes');
      const trips = (await r.json()).data.trips;
      if (mapState.ctl === ctl && state.date === date) ctl.setTracks(trips.map(toTrack));
    } catch (e) { if (e.message !== 'locked') { ctl.setLoading(false); toast(t('load_error')); } }
  };
  const buildMap = (kit) => {
    mapState.kit = kit; mapState.ctl?.destroy();
    const common = { host: mapHost, config: mapConfig, text: textFor(lang), lang };
    if (mapState.mode === 'live') {
      mapState.ctl = kit.createFleetMap({ ...common, mode: 'partner', branches: pins(), connection: 'polling', poll: { live: 10, down: 10 }, loading: true, refresh: pullFleet,
        onViewOrder: (job) => { const id = orderIdByNumber(job.orderNumber); if (id) openOrder(id); }, canViewOrder: (job) => Boolean(orderIdByNumber(job.orderNumber)) });
      mapState.ctl.refresh();
    } else {
      mapState.ctl = kit.createPlayback({ ...common, loading: true }); loadRoutes();
    }
  };
  const mountMap = () => (mapState.kit ? buildMap(mapState.kit) : bootMap(mapHost, (kit) => buildMap(kit)));
  const setMapMode = (m, mount = true) => {
    mapState.mode = m;
    [['m-live', 'live'], ['m-history', 'history']].forEach(([id, k]) => { $(id).setAttribute('aria-pressed', String(m === k)); $(id).className = `h-11 px-3.5 text-sm ${m === k ? 'bg-ink-900 text-ivory dark:bg-brass-500 dark:text-ink-950' : 'bg-white dark:bg-ink-800'}`; });
    const title = $('map-title'); title.dataset.i18n = m === 'live' ? 'drivers_live' : 'map_history_title'; title.textContent = t(title.dataset.i18n);
    $('fleet-count').hidden = m !== 'live';
    if (mount && mapState.open) mountMap();
  };
  const setMapOpen = (open) => {
    mapState.open = open; $('map-body').hidden = !open; $('map-toggle').setAttribute('aria-expanded', String(open)); $('map-toggle').firstElementChild.style.transform = open ? '' : 'rotate(180deg)';
    try { localStorage.setItem('partner_map_open', open ? '1' : '0'); } catch {}
    if (open) { if (mapState.ctl) { mapState.ctl.resume?.(); mapState.ctl.map.invalidateSize(); } else mountMap(); } else mapState.ctl?.suspend?.();
  };
  window.addEventListener('pagehide', () => mapState.ctl?.suspend?.());
  window.addEventListener('pageshow', (e) => { if (e.persisted && mapState.open) mapState.ctl?.resume?.(); });

  /* Wire-up */
  const toast = (m) => { const el = $('toast'); el.innerHTML = `<div class="pointer-events-auto rounded-xl bg-ink-900 px-4 py-2.5 text-sm text-ivory shadow-lg">${esc(m)}</div>`; setTimeout(() => { el.innerHTML = ''; }, 3000); };
  $('prev').addEventListener('click', () => setDate(shift(state.date, -1)));
  $('next').addEventListener('click', () => setDate(shift(state.date, 1)));
  $('today').addEventListener('click', () => setDate(body.dataset.today));
  dateInput.addEventListener('change', () => dateInput.value && setDate(dateInput.value));
  $('v-table').addEventListener('click', () => setView('table')); $('v-grid').addEventListener('click', () => setView('grid'));
  document.querySelectorAll('#lang').forEach((b) => b.addEventListener('click', () => toggleLang(() => { renderKpis(); renderOrders(); setView(state.view); setMapMode(mapState.mode); toasts.refresh(); })));
  $('m-live').addEventListener('click', () => mapState.mode !== 'live' && setMapMode('live'));
  $('m-history').addEventListener('click', () => mapState.mode !== 'history' && setMapMode('history'));
  $('map-toggle').addEventListener('click', () => setMapOpen(!mapState.open));
  $('signout').addEventListener('click', async () => { await api('/lock', { method: 'POST' }).catch(() => {}); location.reload(); });

  /* Live order toasts: an incremental poll (cursor = server time in ms) of new orders and status changes. */
  const toasts = createLiveToasts({
    t: (k, v) => {
      const key = k.startsWith('status.') ? `status_${k.slice(7)}` : (['delivery', 'pickup'].includes(k) ? `t_${k}` : (['cod', 'sadad', 'pay_at_pickup'].includes(k) ? k : `toast_${k}`));
      return String(t(key, v)).replace(/:(\w+)/g, (m, n) => (v && n in v ? v[n] : m));
    },
    onView: (ev) => openOrder(ev.orderId),
    onEvents: () => { if (state.date === body.dataset.today) loadDay(true); },
  });
  let cursor = null;
  const pollEvents = async () => {
    try {
      const r = await api(`/events${cursor === null ? '' : `?since=${cursor}`}`);
      if (!r.ok) return;
      const d = (await r.json()).data; cursor = d.cursor; d.events.forEach((ev) => toasts.push(ev));
    } catch { /* retried on the next tick */ }
  };

  applyLang(); dateInput.value = state.date; setView(state.view); renderKpis(); loadDay(); pollEvents(); setMapMode('live', false); setMapOpen(mapState.open);
  setInterval(() => { if (!document.hidden) { if (state.date === body.dataset.today) loadDay(true); } }, 30000);
  setInterval(() => { if (!document.hidden) pollEvents(); }, 8000);
}
