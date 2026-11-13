<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentEvidence;
use App\Support\PaymentReference;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentEvidenceController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'method' => ['required', 'in:gcash,maya,card,bank_transfer,other'],
            'other_type' => ['nullable', 'required_if:method,other', 'string', 'max:40'],
            'receipt' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=10000,max_height=10000'],
        ]);
        $file = $request->file('receipt');
        $hash = hash_file('sha256', $file->getRealPath());
        if (Payment::where('receipt_image_hash', $hash)->exists()) {
            throw ValidationException::withMessages(['receipt' => 'This receipt image has already been used on a sale.']);
        }
        $path = $file->store('', 'payment_receipts');
        try {
            $proof = PaymentEvidence::create(['id' => (string) Str::uuid(), 'user_id' => $request->user()->id, 'method' => $data['method'],
                'other_type' => $data['method'] === 'other' ? PaymentReference::otherType($data['other_type']) : null,
                'image_path' => $path, 'image_hash' => $hash]);
        } catch (\Throwable $error) {
            Storage::disk('payment_receipts')->delete($path);
            throw $error;
        }

        return response()->json(['id' => $proof->id, 'image_hash' => $hash, 'url' => route('payment-evidence.show', $proof),
            'message' => 'Receipt attached. OCR does not verify payment; check received funds in the store account.'], 201);
    }

    public function show(Request $request, PaymentEvidence $paymentEvidence)
    {
        abort_unless($request->user()->hasRole('admin') || $paymentEvidence->user_id === $request->user()->id, 403);
        $disk = Storage::disk('payment_receipts');
        abort_unless($disk->exists($paymentEvidence->image_path), 404);

        return response()->file($disk->path($paymentEvidence->image_path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
