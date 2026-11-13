<?php

namespace App\Http\Controllers;

use App\Models\DemoPayment;
use App\Services\PaymentSimulator;
use App\Services\QrCode;
use Illuminate\Http\Request;

class PaymentDemoController extends Controller
{
    public function index()
    {
        return view('payment-demo.index');
    }

    public function store(Request $request, PaymentSimulator $simulator)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'wallet' => ['required', 'in:gcash,maya,qrph']]);

        return response()->json($this->snapshot($simulator->create($request->user(), $data)), 201);
    }

    public function status(DemoPayment $payment, PaymentSimulator $simulator)
    {
        return response()->json($this->snapshot($simulator->refresh($payment)));
    }

    public function wallet(DemoPayment $payment, PaymentSimulator $simulator)
    {
        return view('payment-demo.wallet', ['payment' => $simulator->refresh($payment)]);
    }

    public function simulate(Request $request, DemoPayment $payment, PaymentSimulator $simulator)
    {
        $data = $request->validate(['outcome' => ['required', 'in:succeeded,failed,expired,cancelled']]);

        return response()->json($this->snapshot($simulator->refresh($payment, $data['outcome'])));
    }

    public function qr(DemoPayment $payment)
    {
        return response(QrCode::svg(route('payment-demo.wallet', $payment), 260), 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function receipt(DemoPayment $payment, PaymentSimulator $simulator)
    {
        $payment = $simulator->refresh($payment);
        abort_unless($payment->status === 'succeeded', 409, 'A demo receipt is available only after simulated success.');

        return view('payment-demo.receipt', compact('payment'));
    }

    private function snapshot(DemoPayment $payment): array
    {
        return ['simulation' => true, 'id' => $payment->id, 'reference' => $payment->reference(),
            'amount' => $payment->amount, 'currency' => 'PHP', 'wallet' => $payment->wallet, 'status' => $payment->status,
            'expires_at' => $payment->expires_at->toIso8601String(), 'server_time' => now()->toIso8601String(),
            'status_url' => route('payment-demo.status', $payment), 'wallet_url' => route('payment-demo.wallet', $payment),
            'qr_url' => route('payment-demo.qr', $payment), 'receipt_url' => route('payment-demo.receipt', $payment),
            'simulate_url' => route('payment-demo.simulate', $payment)];
    }
}
