<?php

namespace App\Console\Commands;

use App\Models\PaymentEvidence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrunePaymentEvidence extends Command
{
    protected $signature = 'payment-evidence:prune';

    protected $description = 'Delete expired, unused payment-receipt drafts; retain images linked to sales';

    public function handle(): int
    {
        $deleted = 0;
        PaymentEvidence::where('created_at', '<', now()->subHours(config('payment-evidence.draft_hours', 24)))
            ->whereDoesntHave('payment')->chunkById(100, function ($proofs) use (&$deleted) {
                foreach ($proofs as $proof) {
                    DB::transaction(function () use ($proof, &$deleted) {
                        $locked = PaymentEvidence::lockForUpdate()->find($proof->id);
                        if (! $locked || $locked->payment()->exists()) {
                            return;
                        }
                        Storage::disk('payment_receipts')->delete($locked->image_path);
                        $locked->delete();
                        $deleted++;
                    });
                }
            });
        $this->info("Deleted {$deleted} expired unused payment receipt(s).");

        return self::SUCCESS;
    }
}
