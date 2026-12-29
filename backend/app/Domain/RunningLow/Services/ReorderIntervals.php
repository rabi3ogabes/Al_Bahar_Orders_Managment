<?php

namespace App\Domain\RunningLow\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Support\DomainException;

/**
 * "Typically reordered after N days" in the catalogue: per product, with a default per category (a product without its own value takes its
 * category's, or the nearest parent's). Empty = no value. Every change is audited.
 */
class ReorderIntervals
{
    public const MIN = 1;

    public const MAX = 365;

    public function __construct(private readonly AuditLogger $audit) {}

    public function setForProduct(Product $product, mixed $days): void
    {
        $value = $this->clean($days);
        $before = $product->reorder_after_days !== null ? (int) $product->reorder_after_days : null;
        if ($before === $value) {
            return;
        }
        $product->forceFill(['reorder_after_days' => $value])->save();
        $this->audit->log('catalog.reorder_interval', $product, ['reorder_after_days' => $before], ['reorder_after_days' => $value]);
    }

    public function setForCategory(Category $category, mixed $days): void
    {
        $value = $this->clean($days);
        $before = $category->reorder_after_days !== null ? (int) $category->reorder_after_days : null;
        if ($before === $value) {
            return;
        }
        $category->forceFill(['reorder_after_days' => $value])->save();
        $this->audit->log('catalog.reorder_interval', $category, ['reorder_after_days' => $before], ['reorder_after_days' => $value]);
    }

    /** What applies to a product and where it comes from: ['days' => ?int, 'basis' => product|category|null]. */
    public function effective(Product $product): array
    {
        $d = app(RunningLowPredictor::class)->defaults([$product->id])[$product->id] ?? null;

        return ['days' => $d['days'] ?? null, 'basis' => $d['basis'] ?? null];
    }

    private function clean(mixed $days): ?int
    {
        if ($days === null || trim((string) $days) === '') {
            return null;
        }
        if (! is_numeric($days) || (int) $days != $days || (int) $days < self::MIN || (int) $days > self::MAX) {
            throw new DomainException('reorder_interval_invalid', __('reminders.admin.err_days', ['min' => self::MIN, 'max' => self::MAX]), 422);
        }

        return (int) $days;
    }
}
