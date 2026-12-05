<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->cartService->listForUser($request->user()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $item = $this->cartService->addItem(
            user: $request->user(),
            productId: (int) $validated['product_id'],
            quantity: (int) $validated['quantity'],
        );

        return response()->json([
            'message' => 'Item added to cart.',
            'data' => $item,
        ], 201);
    }

    public function update(Request $request, Cart $cart): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $item = $this->cartService->updateQuantity(
            user: $request->user(),
            cartItem: $cart,
            quantity: (int) $validated['quantity'],
        );

        return response()->json([
            'message' => 'Cart updated.',
            'data' => $item,
        ]);
    }

    public function destroy(Request $request, Cart $cart): JsonResponse
    {
        $this->cartService->removeItem($request->user(), $cart);

        return response()->json([
            'message' => 'Item removed from cart.',
        ]);
    }
}
