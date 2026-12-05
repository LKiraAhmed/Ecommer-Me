# Ecommer-Me — SOLID Multi-Vendor E-Commerce REST API (Laravel 12)

A security-hardened, **SOLID** multi-vendor e-commerce backend built with **Laravel 12 (PHP 8.2+)**, **Sanctum 4**, role-based access control (`customer`, `vendor`, `admin`), atomic checkout with pessimistic stock locking, Redis-compatible catalog caching, and automated PHPUnit feature tests.

---

## Architecture & SOLID Principles

```text
app/
├── Contracts/                 # DIP: ProductRepositoryInterface, OrderRepositoryInterface
├── Repositories/              # SRP: EloquentProductRepository, EloquentOrderRepository
├── Services/                  # SRP: OrderCheckoutService, ProductService, CartService, AuthService
├── Policies/                  # Authorization: OrderPolicy (strict IDOR protection)
├── Http/
│   ├── Controllers/Api/V1/    # Thin RESTful controllers returning API Resources
│   ├── Requests/              # Dedicated FormRequest validators
│   ├── Resources/             # Versioned JSON transformers
│   └── Middleware/            # SecurityHeaders & EnsureUserHasRole (RBAC)
```

---

## Security & Reliability Highlights

- **Server-Side Atomic Checkout (`OrderCheckoutService`):** Client-supplied `total_price`, `user_id`, and `status` are never trusted. Totals and coupon discounts are calculated strictly on the server inside `DB::transaction` with `lockForUpdate()` row locks to prevent overselling race conditions.
- **Role-Based Access Control (RBAC):** Dedicated `role:admin` and `role:admin,vendor` middleware protecting categories, products, coupons, and order status transitions.
- **IDOR Protection:** `OrderPolicy` and ownership checks ensure customers can only access or modify their own carts, wishlists, and orders.
- **Tiered Rate Limiting:** Separate limiters for `auth` (`10/min`), `checkout` (`15/min`), and `api` (`60/min`).
- **HTTP Security Headers & Strict CORS:** `SecurityHeaders` middleware + environment-driven `CORS_ALLOWED_ORIGINS`.
- **Versioned Cache Invalidation:** `ProductService` uses Laravel's `Cache` abstraction with automatic version bumping on mutations (works seamlessly with Redis or local file/array cache).

---

## Core API Endpoints (`/api/v1`)

| Domain | Endpoints | Access |
| :--- | :--- | :--- |
| **Health** | `GET /api/health` | Public |
| **Auth** | `POST /auth/register`, `POST /auth/login`, `GET /auth/me`, `POST /auth/logout` | Public (throttled) / Sanctum |
| **Catalog** | `GET /categories`, `GET /products`, `GET /products/{product}`, `GET /products/{product}/reviews` | Public |
| **Customer** | `GET/POST/PATCH/DELETE /cart`, `GET/POST/DELETE /wishlist`, `POST /products/{product}/reviews` | Sanctum |
| **Orders** | `GET /orders`, `POST /orders`, `GET /orders/{order}`, `POST /orders/{order}/cancel` | Sanctum + `OrderPolicy` |
| **Vendor / Admin** | `POST/PATCH/DELETE /products` | Sanctum + `role:admin,vendor` |
| **Admin** | `POST/PATCH/DELETE /categories`, `GET/POST/DELETE /coupons`, `PATCH /orders/{order}/status` | Sanctum + `role:admin` |

---

## Getting Started

### Local Setup
```bash
git clone https://github.com/LKiraAhmed/Ecommer-Me.git
cd Ecommer-Me
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

### Docker
```bash
docker compose up --build
```

### Run Tests
```bash
php artisan test
```
