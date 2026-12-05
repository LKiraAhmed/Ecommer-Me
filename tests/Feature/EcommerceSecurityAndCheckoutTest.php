<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EcommerceSecurityAndCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_registration_login_and_security_headers(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ahmed Customer',
            'email' => 'customer@example.com',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ]);

        $register->assertCreated()
            ->assertJsonPath('user.role', User::ROLE_CUSTOMER)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $token = $register->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'customer@example.com');
    }

    public function test_rbac_blocks_customer_from_admin_and_vendor_endpoints(): void
    {
        $customer = User::query()->create([
            'name' => 'Regular Customer',
            'email' => 'cust@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $category = Category::query()->create(['name' => 'Electronics']);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/categories', ['name' => 'Unauthorized'])->assertForbidden();
        $this->postJson('/api/v1/coupons', [
            'code' => 'HACK99',
            'discount_amount' => 99,
            'expires_at' => now()->addDays(5)->toDateTimeString(),
        ])->assertForbidden();
        $this->postJson('/api/v1/products', [
            'name' => 'Hacked Laptop',
            'price' => 1000,
            'stock' => 5,
            'category_id' => $category->id,
        ])->assertForbidden();
    }

    public function test_atomic_checkout_prevents_price_tampering_applies_coupon_and_decrements_stock(): void
    {
        $customer = User::query()->create([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $category = Category::query()->create(['name' => 'Hardware']);
        $product = Product::query()->create([
            'name' => 'Mechanical Keyboard',
            'description' => 'Hot-swappable RGB keyboard',
            'price' => 150.00,
            'discount_price' => 120.00,
            'stock' => 10,
            'status' => true,
            'category_id' => $category->id,
        ]);

        Coupon::query()->create([
            'code' => 'SAVE20',
            'discount_amount' => 20.00,
            'expires_at' => now()->addWeek(),
        ]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/cart', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertCreated();

        // Attempt price tampering, status injection, and user_id spoofing
        $checkout = $this->postJson('/api/v1/orders', [
            'payment_method' => 'stripe',
            'coupon_code' => 'SAVE20',
            'total_price' => 1,
            'status' => Order::STATUS_DELIVERED,
            'user_id' => 9999,
        ]);

        $checkout->assertCreated()
            ->assertJsonPath('data.user_id', $customer->id)
            ->assertJsonPath('data.subtotal', 240)
            ->assertJsonPath('data.discount_amount', 20)
            ->assertJsonPath('data.total_price', 220)
            ->assertJsonPath('data.status', Order::STATUS_PENDING)
            ->assertJsonPath('data.coupon_code', 'SAVE20');

        $this->assertSame(8, $product->refresh()->stock);
        $this->assertDatabaseCount('carts', 0);
    }

    public function test_idor_protection_prevents_viewing_or_canceling_other_users_orders(): void
    {
        $owner = User::query()->create([
            'name' => 'Order Owner',
            'email' => 'owner@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $attacker = User::query()->create([
            'name' => 'Other User',
            'email' => 'attacker@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $order = Order::query()->create([
            'user_id' => $owner->id,
            'subtotal' => 100,
            'discount_amount' => 0,
            'total_price' => 100,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'cash_on_delivery',
        ]);

        Sanctum::actingAs($attacker);

        $this->getJson("/api/v1/orders/{$order->id}")->assertForbidden();
        $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertForbidden();
        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => Order::STATUS_SHIPPED])->assertForbidden();
    }

    public function test_cart_rejects_quantity_exceeding_stock_and_reviews_update_product_rating(): void
    {
        $customer = User::query()->create([
            'name' => 'Reviewer',
            'email' => 'rev@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $category = Category::query()->create(['name' => 'Audio']);
        $product = Product::query()->create([
            'name' => 'Studio Headphones',
            'price' => 200.00,
            'stock' => 2,
            'status' => true,
            'category_id' => $category->id,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/cart', [
            'product_id' => $product->id,
            'quantity' => 5,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $this->postJson("/api/v1/products/{$product->id}/reviews", [
            'rating' => 5,
            'comment' => 'Crystal clear audio quality.',
        ])->assertCreated();

        $this->assertEquals(5.0, (float) $product->refresh()->rating);
    }
}
