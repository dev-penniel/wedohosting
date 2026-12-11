<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPrice extends Model
{
    protected $fillable = ['product_id', 'cycle', 'price', 'renewal_price', 'setup_fee', 'active'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'renewal_price' => 'decimal:2',
            'setup_fee' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
