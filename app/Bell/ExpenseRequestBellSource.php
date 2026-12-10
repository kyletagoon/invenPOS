<?php

namespace App\Bell;

use App\Models\ExpenseRequest;
use App\Models\User;

class ExpenseRequestBellSource implements BellSource
{
    public function items(User $user): array
    {
        $admin = $user->hasRole('admin');
        $query = ExpenseRequest::with('requester');
        if ($admin) {
            $query->where('status', 'pending')->latest('created_at');
        } else {
            $query->where('requested_by', $user->id)->whereIn('status', ['approved', 'rejected'])
                ->where('reviewed_at', '>=', now()->subDays(7))->latest('reviewed_at');
        }
        return $query->limit(10)->get()->map(fn ($row) => [
            'type' => $row->status,
            'title' => $admin ? 'Expense approval needed' : 'Expense request '.$row->status,
            'body' => ($admin ? ($row->requester?->name ?? 'Staff').': ' : '').'₱'.number_format($row->amount, 2).' – '.$row->description.($row->review_note ? '. Note: '.$row->review_note : ''),
            'time' => $admin ? $row->created_at : $row->reviewed_at,
            'url' => route($admin ? 'admin.expense-approvals.index' : 'expense-requests.index'),
        ])->all();
    }
}
