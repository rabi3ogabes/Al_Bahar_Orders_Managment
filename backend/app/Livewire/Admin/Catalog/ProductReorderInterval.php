<?php

namespace App\Livewire\Admin\Catalog;

use App\Domain\Catalog\Models\Product;
use App\Domain\RunningLow\Services\ReorderIntervals;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Livewire\Component;

/**
 * The product editor's "Typically reordered after N days" (for "Running low?" reminders, docs/api/RUNNING_LOW.md): the product's own value,
 * or empty to take its category's, with the value that applies now shown underneath.
 */
class ProductReorderInterval extends Component
{
    use InteractsWithAdmin;

    public Product $product;

    public string $days = '';

    public function mount(Product $product): void
    {
        abort_unless($this->can('catalog.view'), 403);
        $this->product = $product;
        $this->days = $product->reorder_after_days !== null ? (string) $product->reorder_after_days : '';
    }

    public function save(ReorderIntervals $intervals): void
    {
        abort_unless($this->canGlobally('catalog.edit'), 403);
        $this->attempt(fn () => $intervals->setForProduct($this->product, $this->days), __('reminders.admin.saved'));
        $this->product->refresh();
    }

    public function render(ReorderIntervals $intervals)
    {
        return view('livewire.admin.catalog.product-reorder-interval', ['effective' => $intervals->effective($this->product), 'canEdit' => $this->canGlobally('catalog.edit')]);
    }
}
