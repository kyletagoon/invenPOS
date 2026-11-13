<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoPayment extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'user_id', 'amount', 'wallet', 'status', 'expires_at', 'completed_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'expires_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function reference(): string
    {
        return 'DEMO-'.strtoupper($this->id);
    }
}
