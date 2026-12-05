<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Wishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => Wishlist::query()
                ->with('product')
                ->where('user_id', $request->user()->id)
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        $wishlist = Wishlist::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'product_id' => (int) $validated['product_id'],
        ]);

        return response()->json([
            'message' => 'Added to wishlist.',
            'data' => $wishlist->load('product'),
        ], 201);
    }

    public function destroy(Request $request, Wishlist $wishlist): JsonResponse
    {
        if ($wishlist->user_id !== $request->user()->id) {
            abort(403, 'Forbidden.');
        }

        $wishlist->delete();

        return response()->json([
            'message' => 'Removed from wishlist.',
        ]);
    }
}
