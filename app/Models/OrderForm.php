<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderForm extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'active', 'requires_domain', 'settings'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'requires_domain' => 'boolean', 'settings' => 'array'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
