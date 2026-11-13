<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExchangeReplacement extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2'];
    }
}
