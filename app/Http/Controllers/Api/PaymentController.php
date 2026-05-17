<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use App\Jobs\GenerateInvoiceJob;

class PaymentController extends Controller
{
    public function pay(Order $order): JsonResponse
    {
        if ($order->user_id !== auth()->id()) {
            return response()->json([
                'message' => 'Unauthorized order access.',
            ], 403);
        }

        if ($order->status === Order::STATUS_PAID) {
            return response()->json([
                'message' => 'Order is already paid.',
                'data' => $order->load(['items', 'payment']),
            ]);
        }

        $payment = $order->payment;

        if (! $payment) {
            return response()->json([
                'message' => 'Payment record was not found for this order.',
            ], 404);
        }

        $payment->update([
            'status' => Payment::STATUS_PAID,
            'transaction_reference' => 'TXN-' . Str::upper(Str::random(12)),
            'paid_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PAID,
        ]);

        GenerateInvoiceJob::dispatch($order->id)->onQueue('invoices');

        return response()->json([
            'message' => 'Payment completed successfully. Invoice generation has been queued.',
            'data' => $order->load(['items', 'payment', 'invoice']),
        ]);
    }
}
