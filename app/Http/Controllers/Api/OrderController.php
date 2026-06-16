<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Product;
use Throwable;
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


    public function demoUpdateStockBefore()
     {
    $product = Product::find(1);

    if ($product->stock_quantity < 1) {
        return response()->json(['message' => 'Not enough stock']);
    }

    $product->decrement('stock_quantity', 1);

    return response()->json([
        'message' => 'Before update (NO LOCK)',
        'stock' => $product->stock_quantity
    ]);
    }
 public function demoUpdateStockAfter()
     {
    $product = Product::where('id', 1)
        ->lockForUpdate()
        ->first();

    if ($product->stock_quantity < 1) {
        return response()->json(['message' => 'Not enough stock']);
    }

    $product->decrement('stock_quantity', 1);

    return response()->json([
        'message' => 'After update (WITH LOCK)',
        'stock' => $product->stock_quantity
    ]);
     }

    public function demoAcidBefore(): JsonResponse
{
    $product = Product::query()
        ->where('is_active', true)
        ->first();

    if (! $product) {
        return response()->json([
            'message' => 'No active product found.',
        ], 404);
    }

    if ($product->stock_quantity < 1) {
        return response()->json([
            'message' => 'Not enough stock.',
            'stock' => $product->stock_quantity,
        ], 422);
    }

    $oldStock = $product->stock_quantity;

    $order = Order::create([
        'user_id' => auth()->id(),
        'order_number' => 'ACID-BEFORE-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(5)),
        'status' => Order::STATUS_PENDING_PAYMENT,
        'total_amount' => $product->price,
    ]);

    $order->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit_price' => $product->price,
        'quantity' => 1,
        'total_price' => $product->price,
    ]);

    $product->decrement('stock_quantity', 1);

    /*
     |--------------------------------------------------------------------------
     | Simulated Failure
     |--------------------------------------------------------------------------
     | هنا نعمل خطأ متعمد بعد إنشاء الطلب وإنقاص المخزون
     | وقبل إنشاء الدفع، حتى نثبت أن BEFORE غير آمن.
     */
    return response()->json([
        'message' => 'Simulated failure happened AFTER order creation and stock decrement. No rollback was applied.',
        'result' => [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'old_stock' => $oldStock,
            'new_stock' => $product->fresh()->stock_quantity,
            'payment_created' => false,
            'rollback_applied' => false,
        ],
    ], 500);
}


public function demoAcidAfter(): JsonResponse
{
    try {
        $result = DB::transaction(function () {
            $product = Product::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $product) {
                throw new \RuntimeException('No active product found.');
            }

            if ($product->stock_quantity < 1) {
                throw new \RuntimeException('Not enough stock.');
            }

            $oldStock = $product->stock_quantity;

            $order = Order::create([
                'user_id' => auth()->id(),
                'order_number' => 'ACID-AFTER-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(5)),
                'status' => Order::STATUS_PENDING_PAYMENT,
                'total_amount' => $product->price,
            ]);

            $order->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $product->price,
                'quantity' => 1,
                'total_price' => $product->price,
            ]);

            $product->decrement('stock_quantity', 1);

            /*
             |--------------------------------------------------------------------------
             | Simulated Failure
             |--------------------------------------------------------------------------
             | نفس الخطأ المتعمد، لكن هذه المرة داخل Transaction.
             | المفروض Laravel يعمل Rollback لكل شيء.
             */
            throw new \RuntimeException('Simulated payment failure inside transaction.');

            return [
                'order_id' => $order->id,
                'product_id' => $product->id,
                'old_stock' => $oldStock,
                'new_stock' => $product->fresh()->stock_quantity,
            ];
        });

        return response()->json([
            'message' => 'Transaction completed successfully.',
            'result' => $result,
        ]);
    } catch (Throwable $e) {
        return response()->json([
            'message' => 'Simulated failure happened, but transaction rollback was applied.',
            'error' => $e->getMessage(),
            'rollback_applied' => true,
        ], 422);
    }
}

}
