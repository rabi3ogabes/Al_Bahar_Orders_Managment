<?php

namespace App\Domain\Companies\Models;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's percentage off one category (and the categories under it), 0-50. The deepest category of a product wins over its parents.
 *
 * @property string $id
 * @property string $company_id
 * @property string $category_id
 * @property string $percent
 */
class CompanyPriceRule extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $casts = ['percent' => 'decimal:2'];

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
