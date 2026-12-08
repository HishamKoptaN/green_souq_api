<?php

namespace Tests\Feature\Admin;

use App\Features\Admin\Data\Models\Role;
use App\Features\Notifications\Data\Models\Notification;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminBroadcastTest extends TestCase
{
    private User $admin;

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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('guard_name')->default('sanctum');
            $table->timestamps();
        });
        Schema::create('user_has_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('role_id');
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
        (require database_path('migrations/2026_11_26_000003_create_notification_tables.php'))->up();

        $this->admin = User::create(['name' => 'مشرف', 'user_type' => 'admin']);
        $this->admin->roles()->attach(Role::create(['name' => 'admin']));
    }

    public function test_admin_can_broadcast_a_notification(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/notifications/broadcast', [
                'title' => 'إعلان للجميع',
                'body' => 'نص الإعلان',
                'target_type' => 'all',
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('notifications', [
            'title' => 'إعلان للجميع',
            'target_type' => 'all',
            'user_id' => null,
        ]);
        $this->assertSame(1, Notification::count());
    }

    public function test_role_broadcast_requires_target_value(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/notifications/broadcast', [
                'title' => 'إعلان',
                'body' => 'نص',
                'target_type' => 'role',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['target_value']);
    }
}
