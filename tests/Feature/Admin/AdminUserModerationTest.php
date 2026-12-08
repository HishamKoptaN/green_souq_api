<?php

namespace Tests\Feature\Admin;

use App\Features\Admin\Data\Models\Role;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminUserModerationTest extends TestCase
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
            $table->boolean('verified')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluator_id');
            $table->string('rateable_type');
            $table->unsignedBigInteger('rateable_id');
            $table->unsignedTinyInteger('rating');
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

        $this->admin = User::create(['name' => 'مشرف', 'user_type' => 'admin']);
        $this->admin->roles()->attach(Role::create(['name' => 'admin']));
    }

    public function test_admin_can_verify_and_suspend_a_user(): void
    {
        $user = User::create([
            'name' => 'مزارع',
            'user_type' => 'farmer',
            'verified' => false,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/admin/users/{$user->id}", [
                'verified' => true,
                'is_active' => false,
            ]);

        $response->assertOk();
        $user->refresh();
        $this->assertTrue((bool) $user->verified);
        $this->assertFalse((bool) $user->is_active);
    }
}
