<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Requests\StorePaymentProofRequest;
use App\Models\Order;
use App\Services\Payments\PaymentProofService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PaymentProofController extends Controller
{
    public function store(StorePaymentProofRequest $request, Order $order, PaymentProofService $proofs): RedirectResponse
    {
        try {
            $proofs->store($order, $request->file('proof'));
        } catch (BusinessRuleException $e) {
            return back()->withErrors(['proof' => $e->getMessage()], 'paymentProof');
        }

        return redirect()
            ->route('checkout.success', $order)
            ->with('payment_proof_uploaded', true);
    }

    public function show(Order $order): Response
    {
        $disk = Storage::disk('local');

        abort_unless($order->hasPaymentProof() && $disk->exists($order->payment_proof_path), 404);

        return $disk->response($order->payment_proof_path, null, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
