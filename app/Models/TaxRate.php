<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRate extends Model
{
    protected $fillable = ['name', 'rate', 'country', 'active'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'active' => 'boolean'];
    }
}
