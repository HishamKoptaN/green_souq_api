<?php

namespace Tests\Feature\Notifications;

use App\Features\Notifications\Data\Models\Notification;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NotificationsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firebase_uid')->unique()->nullable();
            $table->string('name')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('title');
            $table->text('body');
            $table->string('type')->nullable();
            $table->json('data')->nullable();
            $table->string('target_type')->default('all');
            $table->string('target_value')->nullable();
            $table->string('priority')->default('normal');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('notification_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id');
            $table->foreignId('user_id');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_authenticated_user_gets_a_plain_notification_list(): void
    {
        $user = User::create(['firebase_uid' => 'n-uid', 'name' => 'اختبار', 'user_type' => 'farmer']);
        Notification::create([
            'user_id' => $user->id,
            'title' => 'عنوان',
            'body' => 'نص الإشعار',
            'target_type' => 'all',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/user/notifications');

        $response->assertOk()->assertJsonCount(1);
        $this->assertSame('عنوان', $response->json('0.title'));
    }

    public function test_marking_a_notification_as_read_updates_the_database(): void
    {
        $user = User::create(['firebase_uid' => 'n-uid-2', 'name' => 'اختبار', 'user_type' => 'farmer']);
        $notification = Notification::create([
            'user_id' => $user->id,
            'title' => 'عنوان',
            'body' => 'نص الإشعار',
            'target_type' => 'all',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/user/notifications/{$notification->id}/read")
            ->assertOk();

        $this->assertTrue((bool) $notification->fresh()->is_read);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_marking_all_notifications_as_read_updates_unread_only(): void
    {
        $user = User::create(['firebase_uid' => 'n-uid-3', 'name' => 'اختبار', 'user_type' => 'farmer']);
        $unread = Notification::create([
            'user_id' => $user->id,
            'title' => 'غير مقروء',
            'body' => 'نص',
            'target_type' => 'all',
        ]);
        $read = Notification::create([
            'user_id' => $user->id,
            'title' => 'مقروء',
            'body' => 'نص',
            'target_type' => 'all',
            'is_read' => true,
            'read_at' => now()->subDay(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/user/notifications/read-all')
            ->assertOk();

        $this->assertTrue((bool) $unread->fresh()->is_read);
        $this->assertNotNull($unread->fresh()->read_at);
        $this->assertTrue((bool) $read->fresh()->is_read);
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $owner = User::create(['firebase_uid' => 'owner-uid', 'name' => 'مالك', 'user_type' => 'farmer']);
        $other = User::create(['firebase_uid' => 'other-uid', 'name' => 'آخر', 'user_type' => 'farmer']);
        $notification = Notification::create([
            'user_id' => $owner->id,
            'title' => 'خاص',
            'body' => 'نص',
            'target_type' => 'user',
        ]);

        $this->actingAs($other, 'sanctum')
            ->postJson("/api/user/notifications/{$notification->id}/read")
            ->assertNotFound();

        $this->assertFalse((bool) $notification->fresh()->is_read);
    }
}
