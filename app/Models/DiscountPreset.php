<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscountPreset extends Model
{
    protected $fillable = ['name', 'type', 'value', 'is_active'];

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'value'     => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** The number without extra zeros: 50 or 12.5 */
    public function plainValue(): string
    {
        return rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.');
    }

    /** What the button shows: 10% or ₱50 */
    public function valueLabel(): string
    {
        return $this->type === 'percent' ? $this->plainValue() . '%' : '₱' . $this->plainValue();
    }
}