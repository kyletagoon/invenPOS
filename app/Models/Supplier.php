<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['supplier_name', 'contact_person', 'phone', 'address'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}