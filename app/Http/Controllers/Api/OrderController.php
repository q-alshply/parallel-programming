<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(): JsonResponse
    {
        $orders = Order::query()
            ->with(['items', 'payment'])
            ->where('user_id', auth()->id())
            ->latest()
            ->paginate(10);

        return response()->json([
            'message' => 'Orders retrieved successfully.',
            'data' => $orders,
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        if ($order->user_id !== auth()->id()) {
            return response()->json([
                'message' => 'Unauthorized order access.',
            ], 403);
        }

        return response()->json([
            'message' => 'Order retrieved successfully.',
            'data' => $order->load(['items', 'payment']),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:cash,fake_card'],
        ]);

        $cartItems = CartItem::query()
            ->with('product')
            ->where('user_id', auth()->id())
            ->get();

        if ($cartItems->isEmpty()) {
            return response()->json([
                'message' => 'Cart is empty.',
            ], 422);
        }

        foreach ($cartItems as $item) {
            if (! $item->product || ! $item->product->isAvailable($item->quantity)) {
                return response()->json([
                    'message' => 'One or more products are not available in the requested quantity.',
                    'product_id' => $item->product_id,
                ], 422);
            }
        }

        $totalAmount = $cartItems->sum(function (CartItem $item) {
            return $item->product->price * $item->quantity;
        });

        $order = Order::create([
            'user_id' => auth()->id(),
            'order_number' => 'ORD-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6)),
            'status' => Order::STATUS_PENDING_PAYMENT,
            'total_amount' => $totalAmount,
        ]);

        foreach ($cartItems as $item) {
            $order->items()->create([
                'product_id' => $item->product_id,
                'product_name' => $item->product->name,
                'unit_price' => $item->product->price,
                'quantity' => $item->quantity,
                'total_price' => $item->product->price * $item->quantity,
            ]);

            $item->product->decrement('stock_quantity', $item->quantity);
        }

        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => $validated['payment_method'],
            'status' => Payment::STATUS_PENDING,
            'amount' => $totalAmount,
        ]);

        CartItem::where('user_id', auth()->id())->delete();

        return response()->json([
            'message' => 'Order created successfully. Please complete payment.',
            'data' => $order->load(['items', 'payment']),
        ], 201);
    }
}
