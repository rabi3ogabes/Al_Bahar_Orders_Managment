<?php

namespace App\Livewire\Admin\Marketing;

use App\Domain\Catalog\Contracts\ProductSearch;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\RunningLow\Services\ReorderIntervals;
use App\Domain\RunningLow\Services\RunningLowPredictor;
use App\Domain\RunningLow\Services\RunningLowService;
use App\Domain\RunningLow\Services\RunningLowSettings;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Marketing > Running low: how the "Running low?" reminders do (sent, opened, reordered within 7 days, the products named most) and the
 * catalogue's "typically reordered after N days", per category and per product. `marketing.view` opens it; the days need `catalog.edit`.
 */
class RunningLowPage extends Component
{
    use InteractsWithAdmin;

    #[Url(except: '')]
    public string $search = '';

    /** @var array<string, string> category id => days typed ('' = no value) */
    public array $categoryDays = [];

    /** @var array<string, string> product id => days typed */
    public array $productDays = [];

    public function mount(): void
    {
        abort_unless($this->canGlobally('marketing.view'), 403);
        foreach (Category::query()->get(['id', 'reorder_after_days']) as $c) {
            $this->categoryDays[$c->id] = $c->reorder_after_days !== null ? (string) $c->reorder_after_days : '';
        }
    }

    public function saveCategory(string $id): void
    {
        abort_unless($this->canGlobally('catalog.edit'), 403);
        $category = Category::find($id);
        if (! $category) {
            return;
        }
        $this->attempt(fn () => app(ReorderIntervals::class)->setForCategory($category, $this->categoryDays[$id] ?? ''), __('reminders.admin.saved'));
    }

    public function saveProduct(string $id): void
    {
        abort_unless($this->canGlobally('catalog.edit'), 403);
        $product = Product::find($id);
        if (! $product) {
            return;
        }
        $this->attempt(fn () => app(ReorderIntervals::class)->setForProduct($product, $this->productDays[$id] ?? ''), __('reminders.admin.saved'));
    }

    public function render(ProductSearch $searcher)
    {
        $products = collect();
        if (trim($this->search) !== '') {
            $q = Product::query()->with(['translations', 'category.translations'])->where('status', '!=', 'archived');
            $searcher->apply($q, mb_substr($this->search, 0, 80), true);
            $products = $q->limit(15)->get();
        } else {
            $products = Product::query()->with(['translations', 'category.translations'])->whereNotNull('reorder_after_days')->orderBy('sku')->limit(30)->get();
        }
        foreach ($products as $p) {
            $this->productDays[$p->id] ??= $p->reorder_after_days !== null ? (string) $p->reorder_after_days : '';
        }
        $effective = app(RunningLowPredictor::class)->defaults($products->pluck('id')->all());

        return view('livewire.admin.marketing.running-low', [
            'enabled' => app(RunningLowSettings::class)->enabled(),
            'stats' => app(RunningLowService::class)->stats(30),
            'categories' => Category::query()->with('translations')->orderBy('parent_id')->orderBy('sort_order')->get(['id', 'parent_id', 'slug', 'sort_order', 'reorder_after_days']),
            'products' => $products,
            'effective' => $effective,
            'canEdit' => $this->canGlobally('catalog.edit'),
        ])->title(__('reminders.admin.title'));
    }
}
