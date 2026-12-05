<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Product $product): JsonResponse
    {
        return response()->json([
            'data' => Review::query()
                ->where('product_id', $product->id)
                ->latest('created_at')
                ->paginate(15),
        ]);
    }

    public function store(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $review = Review::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'product_id' => $product->id],
            ['rating' => $validated['rating'], 'comment' => $validated['comment'] ?? null],
        );

        $avgRating = Review::query()->where('product_id', $product->id)->avg('rating') ?? 0;
        $product->update(['rating' => round((float) $avgRating, 2)]);

        return response()->json([
            'message' => 'Review saved successfully.',
            'data' => $review,
        ], 201);
    }
}
