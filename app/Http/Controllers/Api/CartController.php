<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(): JsonResponse
    {
        $cartItems = CartItem::query()
            ->with('product')
            ->where('user_id', auth()->id())
            ->get();

        $total = $cartItems->sum(function (CartItem $item) {
            return $item->product->price * $item->quantity;
        });

        return response()->json([
            'message' => 'Cart retrieved successfully.',
            'data' => [
                'items' => $cartItems,
                'total' => round($total, 2),
            ],
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = Product::where('is_active', true)
            ->findOrFail($validated['product_id']);

        $cartItem = CartItem::firstOrNew([
            'user_id' => auth()->id(),
            'product_id' => $product->id,
        ]);

        $newQuantity = $cartItem->exists
            ? $cartItem->quantity + $validated['quantity']
            : $validated['quantity'];

        if (! $product->isAvailable($newQuantity)) {
            return response()->json([
                'message' => 'Requested quantity is not available in stock.',
                'available_stock' => $product->stock_quantity,
            ], 422);
        }

        $cartItem->quantity = $newQuantity;
        $cartItem->save();

        return response()->json([
            'message' => 'Product added to cart successfully.',
            'data' => $cartItem->load('product'),
        ]);
    }

    public function update(Request $request, CartItem $cartItem): JsonResponse
    {
        if ($cartItem->user_id !== auth()->id()) {
            return response()->json([
                'message' => 'Unauthorized cart item access.',
            ], 403);
        }

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = $cartItem->product;

        if (! $product->isAvailable($validated['quantity'])) {
            return response()->json([
                'message' => 'Requested quantity is not available in stock.',
                'available_stock' => $product->stock_quantity,
            ], 422);
        }

        $cartItem->update([
            'quantity' => $validated['quantity'],
        ]);

        return response()->json([
            'message' => 'Cart item updated successfully.',
            'data' => $cartItem->load('product'),
        ]);
    }

    public function remove(CartItem $cartItem): JsonResponse
    {
        if ($cartItem->user_id !== auth()->id()) {
            return response()->json([
                'message' => 'Unauthorized cart item access.',
            ], 403);
        }

        $cartItem->delete();

        return response()->json([
            'message' => 'Cart item removed successfully.',
        ]);
    }

    public function clear(): JsonResponse
    {
        CartItem::where('user_id', auth()->id())->delete();

        return response()->json([
            'message' => 'Cart cleared successfully.',
        ]);
    }
}
