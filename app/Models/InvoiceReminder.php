<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceReminder extends Model
{
    protected $fillable = ['name', 'days_offset', 'timing', 'template_key', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
