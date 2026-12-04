<?php

namespace App\Features\Products\Present\Controllers;

use App\Features\Notifications\Data\Models\Notification;
use App\Features\Products\Data\Models\Product;
use App\Features\Users\Data\Models\User;
use App\Features\Products\Data\Models\ProductOrder;
use App\Features\Users\Domain\Enums\UserType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductsController
{
    public function index(Request $request)
    {
        $products = Product::query()
            ->where('seller_id', $request->integer('user_id'))
            ->latest()
            ->get();

        return successRes(['data' => $products]);
    }

    public function store(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        if ($user->user_type !== UserType::SalesEngineer->value) {
            return failureRes('فقط مهندس المبيعات يمكنه إضافة المنتجات', 403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'sometimes|nullable|string|max:1000',
        ]);

        $product = Product::create([
            'seller_id' => $user->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        return successRes(['data' => $product], 201);
    }

    public function orders(Request $request)
    {
        $orders = ProductOrder::query()
            ->where('product_id', $request->integer('product_id'))
            ->latest()
            ->get();

        return successRes(['data' => $orders]);
    }

    public function order(Request $request, string $id)
    {
        $user = Auth::guard('sanctum')->user();
        $product = Product::findOrFail($id);
        $data = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $order = ProductOrder::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'quantity' => $data['quantity'],
            'status' => 'requested',
        ]);

        Notification::create([
            'user_id' => $product->seller_id,
            'title' => 'طلب عدد جديد',
            'body' => 'تم طلب '.$data['quantity'].' من '.$product->name,
            'type' => 'product_order',
            'data' => [
                'product_id' => $product->id,
                'order_id' => $order->id,
                'quantity' => $data['quantity'],
                'user_id' => $user->id,
            ],
            'is_read' => false,
            'target_type' => ProductOrder::class,
            'target_value' => (string) $order->id,
            'sender_type' => User::class,
            'sender_id' => $user->id,
        ]);

        return successRes(['data' => $order], 201);
    }
}
