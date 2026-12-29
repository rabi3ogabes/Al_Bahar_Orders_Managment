<?php

namespace App\Livewire\Admin\Kits;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Kits\Models\Kit;
use App\Domain\Kits\Models\KitSale;
use App\Domain\Kits\Services\KitAdmin;
use App\Domain\Kits\Support\KitPricing;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Pricing\Services\PriceResolver;
use App\Livewire\Admin\Concerns\StoresCatalogMedia;
use App\Livewire\Admin\Concerns\WithAdminTable;
use App\Support\BusinessTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Marketing > Ready-made kits («الباقات الجاهزة», docs/api/KITS.md section 6): the kits with their state and sales, and the editor (names,
 * description, pictures, components, the price rule with a live "customer saves" example, dates, limit per customer, show on home, active).
 * The rules live in KitAdmin / KitPricing; this screen collects the input and answers in plain words.
 */
class KitIndex extends Component
{
    use StoresCatalogMedia, WithAdminTable, WithFileUploads;

    public const FILTERS = ['all', 'live', 'scheduled', 'off', 'ended'];

    #[Url(except: 'all')]
    public string $filterState = 'all';

    public bool $showEditor = false;

    #[Locked]
    public ?string $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array{variant_id: string, quantity: int|string}> */
    public array $items = [];

    /** @var list<string> media paths already saved */
    public array $images = [];

    /** @var array<int, mixed> new uploads */
    public array $uploads = [];

    public string $productSearch = '';

    public bool $showDelete = false;

    #[Locked]
    public ?string $confirmingDelete = null;

    public function create(): void
    {
        abort_unless($this->can('kits.create'), 403);
        $this->resetEditor();
        $this->showEditor = true;
    }

    public function edit(string $id): void
    {
        abort_unless($this->can('kits.view'), 403);
        $kit = Kit::with('items')->findOrFail($id);
        $this->resetEditor();
        $this->editingId = $kit->id;
        $this->form = [
            'name_en' => $kit->name_en, 'name_ar' => $kit->name_ar, 'slug' => $kit->slug,
            'description_en' => (string) $kit->description_en, 'description_ar' => (string) $kit->description_ar,
            'pricing_type' => $kit->pricing_type, 'price' => $kit->price, 'percent_off' => $kit->percent_off !== null ? rtrim(rtrim((string) $kit->percent_off, '0'), '.') : null,
            'starts_at' => $kit->starts_at ? BusinessTime::local($kit->starts_at)->format('Y-m-d\TH:i') : '',
            'ends_at' => $kit->ends_at ? BusinessTime::local($kit->ends_at)->format('Y-m-d\TH:i') : '',
            'per_customer_limit' => $kit->per_customer_limit, 'show_on_home' => $kit->show_on_home, 'is_active' => $kit->is_active, 'sort_order' => $kit->sort_order,
        ];
        $this->items = $kit->items->map(fn ($i) => ['variant_id' => $i->product_variant_id, 'quantity' => $i->quantity])->values()->all();
        $this->images = array_values((array) ($kit->images ?? []));
        $this->showEditor = true;
    }

    public function addVariant(string $variantId): void
    {
        if (! ProductVariant::whereKey($variantId)->exists() || collect($this->items)->contains('variant_id', $variantId)) {
            return;
        }
        $this->items[] = ['variant_id' => $variantId, 'quantity' => 1];
        $this->productSearch = '';
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function removeImage(int $index): void
    {
        unset($this->images[$index]);
        $this->images = array_values($this->images);
    }

    public function save(KitAdmin $kits): void
    {
        abort_unless($this->can($this->editingId ? 'kits.edit' : 'kits.create'), 403);
        $data = $this->validate([
            'form.name_en' => 'required|string|max:255', 'form.name_ar' => 'required|string|max:255', 'form.slug' => 'nullable|string|max:100|regex:/^[a-z0-9\-]*$/',
            'form.description_en' => 'nullable|string|max:4000', 'form.description_ar' => 'nullable|string|max:4000',
            'form.pricing_type' => 'required|in:'.implode(',', Kit::PRICING),
            'form.price' => 'nullable|required_if:form.pricing_type,fixed|numeric|min:0.01|max:1000000|regex:/^\d+(\.\d{1,2})?$/',
            'form.percent_off' => 'nullable|required_if:form.pricing_type,percent|numeric|min:1|max:90',
            'form.starts_at' => 'nullable|date', 'form.ends_at' => 'nullable|date|after:form.starts_at',
            'form.per_customer_limit' => 'nullable|integer|min:1|max:99', 'form.show_on_home' => 'boolean', 'form.is_active' => 'boolean', 'form.sort_order' => 'nullable|integer|min:-999|max:999',
            'items' => 'required|array|min:1|max:20', 'items.*.variant_id' => 'required|uuid', 'items.*.quantity' => 'required|integer|min:1|max:99',
            'uploads' => 'array|max:6', 'uploads.*' => self::imageRule(4096),
        ], [], ['form.name_en' => __('kits.admin.name_en'), 'form.name_ar' => __('kits.admin.name_ar'), 'form.price' => __('kits.admin.price'), 'form.percent_off' => __('kits.admin.percent_off'),
            'form.ends_at' => __('kits.admin.ends_at'), 'items' => __('kits.admin.components')]);
        $f = $data['form'];
        $paths = $this->images;
        foreach ($this->uploads as $file) {
            $paths[] = $this->storeMedia($file, 'kits');
        }
        $fields = [
            'name_en' => trim(strip_tags($f['name_en'])), 'name_ar' => trim(strip_tags($f['name_ar'])), 'slug' => $f['slug'] ?? null,
            'description_en' => ($d = trim(strip_tags((string) ($f['description_en'] ?? '')))) !== '' ? $d : null,
            'description_ar' => ($d = trim(strip_tags((string) ($f['description_ar'] ?? '')))) !== '' ? $d : null,
            'pricing_type' => $f['pricing_type'], 'price' => $f['price'] ?? null, 'percent_off' => $f['percent_off'] ?? null,
            'starts_at' => ($f['starts_at'] ?? '') !== '' ? CarbonImmutable::parse($f['starts_at'], BusinessTime::zone()) : null,
            'ends_at' => ($f['ends_at'] ?? '') !== '' ? CarbonImmutable::parse($f['ends_at'], BusinessTime::zone()) : null,
            'per_customer_limit' => in_array($f['per_customer_limit'] ?? null, [null, ''], true) ? null : (int) $f['per_customer_limit'],
            'show_on_home' => (bool) ($f['show_on_home'] ?? true), 'is_active' => (bool) ($f['is_active'] ?? false), 'sort_order' => (int) ($f['sort_order'] ?? 0),
            'images' => array_slice($paths, 0, 6) ?: null,
        ];
        $kit = $this->editingId ? Kit::findOrFail($this->editingId) : null;
        $items = array_map(fn ($i) => ['variant_id' => (string) $i['variant_id'], 'quantity' => (int) $i['quantity']], $data['items']);
        $saved = $this->attempt(fn () => $kits->save(auth()->user(), $kit, $fields, $items), $kit ? __('kits.admin.saved') : __('kits.admin.created'));
        if ($saved) {
            $this->showEditor = false;
            $this->resetEditor();
        }
    }

    public function toggle(string $id, KitAdmin $kits): void
    {
        abort_unless($this->can('kits.edit'), 403);
        $kit = Kit::findOrFail($id);
        $this->attempt(fn () => $kits->toggle(auth()->user(), $kit), $kit->is_active ? __('kits.admin.switched_off') : __('kits.admin.switched_on'));
    }

    public function askDelete(string $id): void
    {
        abort_unless($this->can('kits.delete'), 403);
        $this->confirmingDelete = Kit::findOrFail($id)->id;
        $this->showDelete = true;
    }

    public function deleteKit(KitAdmin $kits): void
    {
        abort_unless($this->can('kits.delete'), 403);
        $kit = $this->confirmingDelete ? Kit::find($this->confirmingDelete) : null;
        $this->confirmingDelete = null;
        $this->showDelete = false;
        if ($kit) {
            $this->attempt(fn () => $kits->delete(auth()->user(), $kit), __('kits.admin.deleted'));
        }
    }

    private function resetEditor(): void
    {
        $this->editingId = null;
        $this->form = ['name_en' => '', 'name_ar' => '', 'slug' => '', 'description_en' => '', 'description_ar' => '', 'pricing_type' => Kit::PERCENT, 'price' => null,
            'percent_off' => 10, 'starts_at' => '', 'ends_at' => '', 'per_customer_limit' => null, 'show_on_home' => true, 'is_active' => true, 'sort_order' => 0];
        $this->items = [];
        $this->images = [];
        $this->uploads = [];
        $this->productSearch = '';
        $this->resetValidation();
    }

    public function render(PriceResolver $prices)
    {
        abort_unless($this->can('kits.view'), 403);
        $now = now();
        $s = trim($this->search);
        $live = fn ($q) => $q->join('orders', 'orders.id', '=', 'kit_sales.order_id')->where('orders.status', '!=', OrderStatus::Cancelled->value);
        $rows = Kit::query()->withCount('items')
            ->addSelect(['sold' => KitSale::query()->tap($live)->selectRaw('coalesce(sum(kit_sales.quantity), 0)')->whereColumn('kit_sales.kit_id', 'kits.id'),
                'revenue' => KitSale::query()->tap($live)->selectRaw('coalesce(sum(kit_sales.kit_total), 0)')->whereColumn('kit_sales.kit_id', 'kits.id'),
                'saved' => KitSale::query()->tap($live)->selectRaw('coalesce(sum(kit_sales.savings), 0)')->whereColumn('kit_sales.kit_id', 'kits.id'),
                'any_sales' => KitSale::query()->selectRaw('count(*)')->whereColumn('kit_sales.kit_id', 'kits.id')])
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'ilike', "%{$s}%")->orWhere('name_ar', 'ilike', "%{$s}%")))
            ->when($this->filterState === 'live', fn ($q) => $q->onSale($now))
            ->when($this->filterState === 'scheduled', fn ($q) => $q->where('is_active', true)->where('starts_at', '>', $now))
            ->when($this->filterState === 'off', fn ($q) => $q->where('is_active', false)->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', $now)))
            ->when($this->filterState === 'ended', fn ($q) => $q->where('ends_at', '<=', $now))
            ->orderBy('sort_order')->orderByDesc('created_at')->paginate($this->perPage);
        $since = now()->subDays(30);
        $month = KitSale::query()->tap($live)->where('kit_sales.created_at', '>=', $since)
            ->selectRaw('coalesce(sum(kit_sales.quantity),0) as sold, coalesce(sum(kit_sales.kit_total),0) as revenue, coalesce(sum(kit_sales.savings),0) as saved, count(distinct kit_sales.order_id) as orders')
            ->toBase()->first();

        return view('livewire.admin.kits.kits', [
            'rows' => $rows,
            'now' => $now,
            'kpis' => ['live' => Kit::query()->onSale($now)->count(), 'sold' => (int) ($month->sold ?? 0), 'orders' => (int) ($month->orders ?? 0),
                'revenue' => Money::of((string) ($month->revenue ?? '0')), 'saved' => Money::of((string) ($month->saved ?? '0'))],
            'canCreate' => $this->can('kits.create'), 'canEdit' => $this->can('kits.edit'), 'canDelete' => $this->can('kits.delete'),
            'editor' => $this->showEditor ? $this->editorData($prices) : null,
        ])->title(__('kits.admin.title'));
    }

    /** @return array<string, mixed> */
    private function editorData(PriceResolver $prices): array
    {
        $term = trim($this->productSearch);
        $like = '%'.addcslashes($term, '%_\\').'%';
        $picked = collect($this->items)->pluck('variant_id')->filter(fn ($id) => is_string($id) && Str::isUuid($id))->all();
        $matches = mb_strlen($term) >= 2
            ? Product::query()->with(['translations', 'variants.attributeValues', 'images'])->where('status', '!=', 'archived')
                ->where(fn ($w) => $w->where('sku', 'ilike', $like)->orWhereHas('translations', fn ($t) => $t->where('name', 'ilike', $like))->orWhereHas('variants', fn ($v) => $v->where('sku', 'ilike', $like)))
                ->orderBy('sku')->limit(8)->get()
                ->flatMap(fn (Product $p) => $p->variants->reject(fn ($v) => in_array($v->id, $picked, true))->map(fn ($v) => ['variant_id' => $v->id, 'name' => $p->trans('name'),
                    'variant' => $v->displayName(), 'sku' => $v->sku, 'image' => $p->images->first()?->url(160)]))->take(10)->values()
            : collect();
        $variants = ProductVariant::with(['product.translations', 'product.images', 'attributeValues'])->whereIn('id', $picked)->get()->keyBy('id');
        $prices->prime($variants->values(), null);
        $total = Money::zero();
        $rows = [];
        foreach ($this->items as $i => $item) {
            $v = $variants[$item['variant_id']] ?? null;
            $unit = $v ? ($prices->resolve($v, null)?->final() ?? Money::zero()) : Money::zero();
            $qty = max(1, (int) ($item['quantity'] ?: 1));
            $total = $total->plus($unit->times($qty));
            $rows[$i] = ['name' => $v?->product->trans('name') ?? '—', 'variant' => $v?->displayName(), 'sku' => $v?->sku, 'image' => $v?->product->images->first()?->url(160), 'unit' => $unit];
        }
        $example = null;
        $type = $this->form['pricing_type'] ?? Kit::PERCENT;
        $valid = $type === Kit::FIXED ? is_numeric($this->form['price'] ?? null) && (float) $this->form['price'] > 0 : is_numeric($this->form['percent_off'] ?? null) && (float) $this->form['percent_off'] > 0 && (float) $this->form['percent_off'] < 100;
        if ($total->isPositive() && $valid) {
            $probe = new Kit(['pricing_type' => $type, 'price' => $type === Kit::FIXED ? number_format((float) $this->form['price'], 2, '.', '') : null,
                'percent_off' => $type === Kit::PERCENT ? (string) $this->form['percent_off'] : null]);
            $example = KitPricing::summary($probe, $total);
            $example['too_high'] = $type === Kit::FIXED && Money::of(number_format((float) $this->form['price'], 2, '.', ''))->greaterThanOrEqual($total);
        }

        return ['matches' => $matches, 'rows' => $rows, 'total' => $total, 'example' => $example,
            'images' => array_map(fn ($p) => self::mediaUrl($p), $this->images),
            'uploads' => array_values(array_filter(array_map(fn ($u) => $u instanceof TemporaryUploadedFile && $u->isPreviewable() ? $u->temporaryUrl() : null, $this->uploads)))];
    }
}
