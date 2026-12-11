<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $fillable = ['code', 'name', 'symbol', 'rate', 'is_default', 'active'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:6', 'is_default' => 'boolean', 'active' => 'boolean'];
    }
}
