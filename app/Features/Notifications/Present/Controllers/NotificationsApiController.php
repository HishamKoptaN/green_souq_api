<?php

namespace App\Features\Notifications\Present\Controllers;

use App\Features\Notifications\Present\Resources\NotificationResource;
use App\Features\Notifications\Data\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationsApiController
{
    public function get(Request $request)
    {
        try {
            $currentUser = Auth::guard('sanctum')->user();
            $query = Notification::query();
            if (! $currentUser) {
                return failureRes(
                    'User not authenticated',
                    401
                );
            }
            $query->where(function ($q) use ($currentUser) {
                $q->where('user_id', $currentUser->id)
                    ->orWhere('target_type', 'all')
                    ->orWhere(function ($subQuery) use ($currentUser) {
                        $subQuery->where('target_type', 'role')
                            ->whereIn('target_value', array_filter([$currentUser->user_type]));
                    })
                    ->orWhere(function ($subQuery) {
                        $subQuery->where('target_type', 'topic')
                            ->whereIn('target_value', ['general', 'system_alerts', 'new_orders']);
                    });
            });
            if ($request->has('read') && $request->get('read') !== null) {
                $query->where('is_read', $request->get('read'));
            }
            if ($request->has('type') && ! empty($request->get('type'))) {
                $query->where('type', $request->get('type'));
            }
            if ($request->has('priority') && ! empty($request->get('priority'))) {
                $query->where('priority', $request->get('priority'));
            }
            if ($request->has('query') && ! empty($request->get('query'))) {
                $search = $request->get('query');
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'LIKE', "%{$search}%")
                        ->orWhere('body', 'LIKE', "%{$search}%")
                        ->orWhere('id', 'LIKE', "%{$search}%");
                });
            }
            $notifications = $query->orderBy('created_at', 'desc')->take(30)->get();
            foreach ($request->query() as $key => $value) {
                if (! empty($value)) {
                    $notifications->appends([$key => $value]);
                }
            }

            return successRes(NotificationResource::collection($notifications)->resolve(), 200);
        } catch (\Exception $e) {
            report($e);

            return failureRes('تعذّر تحميل الإشعارات، الرجاء المحاولة مرة أخرى');
        }
    }

    public function markAsRead(Request $request, $id)
    {
        try {
            $notification = Notification::find($id);
            if (! $notification) {
                return failureRes(
                    'Notification not found',
                    404
                );
            }
            $notification->markAsRead();

            return successRes(
                'Notification marked as read'
            );
        } catch (\Exception $e) {
            report($e);

            return failureRes('تعذّر تحديد الإشعار كمقروء، الرجاء المحاولة مرة أخرى');
        }
    }

    public function markAllAsRead(Request $request)
    {
        try {
            $currentUser = auth()->user();
            if (! $currentUser) {
                return failureRes(
                    'User not authenticated',
                    401
                );
            }
            $query = Notification::query();
            $query->where(function ($q) use ($currentUser) {
                $q->where('user_id', $currentUser->id)
                    ->orWhere('target_type', 'all')
                    ->orWhere(function ($subQuery) use ($currentUser) {
                        $subQuery->where('target_type', 'role')
                            ->whereIn('target_value', array_filter([$currentUser->user_type]));
                    })
                    ->orWhere(function ($subQuery) {
                        $subQuery->where('target_type', 'topic')
                            ->whereIn('target_value', ['general', 'system_alerts', 'new_orders']);
                    });
            });
            $query->where('is_read', false)->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

            return successRes(
                'All notifications marked as read'
            );
        } catch (\Exception $e) {
            report($e);

            return failureRes('تعذّر تحديد الإشعارات كمقروءة، الرجاء المحاولة مرة أخرى');
        }
    }

    public function delete(Request $request, $id)
    {
        try {
            $notification = Notification::find($id);

            if (! $notification) {
                return failureRes(
                    'Notification not found',
                    404
                );
            }
            $notification->delete();

            return successRes(
                'Notification deleted successfully'
            );
        } catch (\Exception $e) {
            report($e);

            return failureRes('تعذّر حذف الإشعار، الرجاء المحاولة مرة أخرى');
        }
    }
}
