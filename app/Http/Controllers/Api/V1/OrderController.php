<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\OrderRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderCheckoutService $checkoutService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = $this->orders->paginateForUser(
            user: $request->user(),
            filters: $request->only(['status']),
            perPage: (int) $request->integer('per_page', 15),
        );

        return OrderResource::collection($orders);
    }

    public function store(CheckoutRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $order = $this->checkoutService->checkout(
            user: $request->user(),
            paymentMethod: $validated['payment_method'],
            couponCode: $validated['coupon_code'] ?? null,
        );

        return (new OrderResource($order))
            ->additional(['message' => 'Order placed successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        $this->authorize('view', $order);

        return new OrderResource($order->load('items.product'));
    }

    public function updateStatus(Request $request, Order $order): OrderResource
    {
        $this->authorize('updateStatus', $order);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(Order::STATUSES)],
        ]);

        $updated = $this->orders->update($order, ['status' => $validated['status']]);

        return (new OrderResource($updated))
            ->additional(['message' => 'Order status updated.']);
    }

    public function cancel(Order $order): OrderResource
    {
        $this->authorize('cancel', $order);

        $updated = $this->orders->update($order, ['status' => Order::STATUS_CANCELED]);

        return (new OrderResource($updated))
            ->additional(['message' => 'Order canceled.']);
    }
}
