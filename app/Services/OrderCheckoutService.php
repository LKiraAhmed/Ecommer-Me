<?php

namespace App\Services;

use App\Contracts\OrderRepositoryInterface;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCheckoutService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
    ) {}

    /**
     * Atomically creates an order from the authenticated user's cart.
     * Prices, discounts, and stock are computed strictly on the server
     * to prevent client-side price tampering and overselling race conditions.
     */
    public function checkout(User $user, string $paymentMethod, ?string $couponCode = null): Order
    {
        return DB::transaction(function () use ($user, $paymentMethod, $couponCode): Order {
            $cartItems = Cart::query()
                ->where('user_id', $user->id)
                ->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $productIds = $cartItems->pluck('product_id')->all();
            $lockedProducts = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = 0.0;
            $lineItems = [];

            foreach ($cartItems as $cartItem) {
                $product = $lockedProducts->get($cartItem->product_id);

                if (! $product || ! $product->status) {
                    throw ValidationException::withMessages([
                        'cart' => ["Product #{$cartItem->product_id} is no longer available."],
                    ]);
                }

                if ($product->stock < $cartItem->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => ["Insufficient stock for {$product->name} (available: {$product->stock})."],
                    ]);
                }

                $unitPrice = $product->effectivePrice();
                $subtotal += $unitPrice * $cartItem->quantity;

                $lineItems[] = [
                    'product' => $product,
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $unitPrice,
                ];
            }

            $discountAmount = 0.0;
            $appliedCoupon = null;

            if ($couponCode !== null && trim($couponCode) !== '') {
                $coupon = Coupon::query()
                    ->where('code', trim($couponCode))
                    ->first();

                if (! $coupon || ! $coupon->isValid()) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['Invalid or expired coupon code.'],
                    ]);
                }

                $discountAmount = min((float) $coupon->discount_amount, $subtotal);
                $appliedCoupon = $coupon->code;
            }

            $totalPrice = round(max($subtotal - $discountAmount, 0.0), 2);

            $order = $this->orders->create([
                'user_id' => $user->id,
                'subtotal' => round($subtotal, 2),
                'discount_amount' => round($discountAmount, 2),
                'coupon_code' => $appliedCoupon,
                'total_price' => $totalPrice,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $paymentMethod,
            ]);

            foreach ($lineItems as $item) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $item['product']->id,
                    'quantity' => $item['quantity'],
                    'price' => $item['unit_price'],
                ]);

                $item['product']->decrement('stock', $item['quantity']);
            }

            Cart::query()->where('user_id', $user->id)->delete();

            return $order->load('items.product');
        });
    }
}
