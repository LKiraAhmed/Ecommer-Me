<?php

namespace App\Services;

use App\Contracts\ProductRepositoryInterface;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ProductService
{
    private const CACHE_VERSION_KEY = 'products_catalog_version';

    public function __construct(
        private readonly ProductRepositoryInterface $products,
    ) {}

    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        $cacheKey = 'products:v'.$version.':'.hash('sha256', (string) json_encode([$filters, $perPage]));

        return Cache::remember($cacheKey, 300, fn () => $this->products->paginate($filters, $perPage));
    }

    public function create(array $data, ?UploadedFile $image = null): Product
    {
        if ($image !== null) {
            $path = $image->store('products', 'public');
            $data['image'] = Storage::url($path);
        }

        $product = $this->products->create($data);
        $this->invalidateCache();

        return $product->load('category');
    }

    public function update(Product $product, array $data, ?UploadedFile $image = null): Product
    {
        if ($image !== null) {
            $path = $image->store('products', 'public');
            $data['image'] = Storage::url($path);
        }

        $updated = $this->products->update($product, $data);
        $this->invalidateCache();

        return $updated;
    }

    public function delete(Product $product): bool
    {
        $deleted = $this->products->delete($product);
        $this->invalidateCache();

        return $deleted;
    }

    private function invalidateCache(): void
    {
        Cache::increment(self::CACHE_VERSION_KEY);
    }
}
