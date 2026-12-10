<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseRequest extends Model
{
    protected $fillable = ['request_id', 'requested_by', 'amount', 'expense_category', 'description', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'expense_id'];
    protected $casts = ['amount' => 'decimal:2', 'reviewed_at' => 'datetime'];

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }
}
