<?php

namespace App\Features\Products\Present\Controllers;

use App\Features\Firebase\Domain\UseCases\FirebaseUseCases;
use App\Features\Notifications\Data\Models\Notification;
use App\Features\Products\Data\Models\Product;
use App\Features\Users\Data\Models\User;
use App\Features\Products\Data\Models\ProductOrder;
use App\Features\Users\Domain\Enums\UserType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Messaging\CloudMessage;
use Throwable;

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

    public function updateOrderStatus(Request $request, string $id)
    {
        $user = Auth::guard('sanctum')->user();
        $order = ProductOrder::findOrFail($id);
        $product = Product::findOrFail($order->product_id);

        if ((int) $product->seller_id !== (int) $user->id) {
            return failureRes('فقط مهندس المبيعات يمكنه تحديث حالة الطلب', 403);
        }

        $data = $request->validate([
            'status' => 'required|in:requested,accepted,fulfilled,rejected',
            'reason' => 'sometimes|nullable|string|max:500',
        ]);

        $order->update(['status' => $data['status']]);
        $order->refresh();

        $this->notifyOrderUser($order, $product, $user->id, $data['reason'] ?? null);

        return successRes(['data' => $order]);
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

        $notification = Notification::create([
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

        $this->notifySeller($notification, (int) $product->seller_id, $product->id, $order->id, $data['quantity']);

        return successRes(['data' => $order], 201);
    }

    private function notifySeller(Notification $notification, int $sellerId, int $productId, int $orderId, int $quantity): void
    {
        try {
            DB::table('notification_user')->insertOrIgnore([
                'notification_id' => $notification->id,
                'user_id' => $sellerId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        $tokens = [];
        try {
            $tokens = DB::table('fcm_tokens')
                ->where('user_id', $sellerId)
                ->pluck('fcm_token')
                ->filter()
                ->all();
        } catch (Throwable $e) {
            report($e);

            return;
        }

        if ($tokens === []) {
            return;
        }

        try {
            $message = CloudMessage::new()
                ->withNotification(['title' => $notification->title, 'body' => $notification->body])
                ->withData([
                    'type' => 'product_order',
                    'product_id' => (string) $productId,
                    'order_id' => (string) $orderId,
                    'quantity' => (string) $quantity,
                    'notification_id' => (string) $notification->id,
                ]);
            app(FirebaseUseCases::class)->getMessaging()->sendMulticast($message, $tokens);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notifyOrderUser(ProductOrder $order, Product $product, int $sellerId, ?string $reason = null): void
    {
        $status = $order->status;
        $title = match ($status) {
            'accepted' => 'تم قبول طلبك',
            'fulfilled' => 'تم تنفيذ طلبك',
            'rejected' => 'تم رفض طلبك',
            default => 'تحديث حالة طلبك',
        };
        $body = 'المنتج '.$product->name.' — الحالة: '.$status.($reason ? ' — '.$reason : '');

        try {
            $notification = Notification::create([
                'user_id' => $order->user_id,
                'title' => $title,
                'body' => $body,
                'type' => 'product_order_status',
                'data' => [
                    'product_id' => $product->id,
                    'order_id' => $order->id,
                    'quantity' => $order->quantity,
                    'status' => $status,
                    'reason' => $reason,
                ],
                'is_read' => false,
                'target_type' => ProductOrder::class,
                'target_value' => (string) $order->id,
                'sender_type' => User::class,
                'sender_id' => $sellerId,
            ]);

            DB::table('notification_user')->insertOrIgnore([
                'notification_id' => $notification->id,
                'user_id' => $order->user_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $tokens = [];
        try {
            $tokens = DB::table('fcm_tokens')
                ->where('user_id', $order->user_id)
                ->pluck('fcm_token')
                ->filter()
                ->all();
        } catch (Throwable $e) {
            report($e);

            return;
        }

        if ($tokens === []) {
            return;
        }

        try {
            $message = CloudMessage::new()
                ->withNotification(['title' => $title, 'body' => $body])
                ->withData([
                    'type' => 'product_order_status',
                    'product_id' => (string) $product->id,
                    'order_id' => (string) $order->id,
                    'status' => $status,
                    'reason' => $reason ?? '',
                    'notification_id' => (string) $notification->id,
                ]);
            app(FirebaseUseCases::class)->getMessaging()->sendMulticast($message, $tokens);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
