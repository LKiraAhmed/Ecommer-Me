<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function listForUser(User $user): Collection
    {
        return Cart::query()
            ->with('product.category')
            ->where('user_id', $user->id)
            ->get();
    }

    public function addItem(User $user, int $productId, int $quantity): Cart
    {
        $product = Product::query()->findOrFail($productId);

        $existing = Cart::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->first();

        $newQuantity = ($existing?->quantity ?? 0) + $quantity;

        if (! $product->status || $product->stock < $newQuantity) {
            throw ValidationException::withMessages([
                'quantity' => ["Requested quantity exceeds available stock ({$product->stock})."],
            ]);
        }

        if ($existing) {
            $existing->update(['quantity' => $newQuantity]);

            return $existing->refresh()->load('product');
        }

        return Cart::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ])->load('product');
    }

    public function updateQuantity(User $user, Cart $cartItem, int $quantity): Cart
    {
        if ($cartItem->user_id !== $user->id) {
            abort(403, 'Forbidden.');
        }

        $product = $cartItem->product;

        if (! $product || $product->stock < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => ['Requested quantity exceeds available stock.'],
            ]);
        }

        $cartItem->update(['quantity' => $quantity]);

        return $cartItem->refresh()->load('product');
    }

    public function removeItem(User $user, Cart $cartItem): void
    {
        if ($cartItem->user_id !== $user->id) {
            abort(403, 'Forbidden.');
        }

        $cartItem->delete();
    }
}
