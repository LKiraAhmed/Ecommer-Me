<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $products = $this->productService->list(
            filters: $request->only(['category_id', 'status', 'search', 'min_price', 'max_price']),
            perPage: (int) $request->integer('per_page', 15),
        );

        return ProductResource::collection($products);
    }

    public function show(Product $product): ProductResource
    {
        $product->increment('views');

        return new ProductResource($product->load('category'));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->productService->create(
            data: $request->validated(),
            image: $request->file('image'),
        );

        return (new ProductResource($product))
            ->additional(['message' => 'Product created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $updated = $this->productService->update(
            product: $product,
            data: $request->validated(),
            image: $request->file('image'),
        );

        return (new ProductResource($updated))
            ->additional(['message' => 'Product updated successfully.']);
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->productService->delete($product);

        return response()->json([
            'message' => 'Product deleted successfully.',
        ]);
    }
}
