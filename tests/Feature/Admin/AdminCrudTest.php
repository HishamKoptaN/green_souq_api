<?php

namespace Tests\Feature\Admin;

use App\Features\Admin\Data\Models\Role;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminCrudTest extends TestCase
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
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluator_id');
            $table->string('rateable_type');
            $table->unsignedBigInteger('rateable_id');
            $table->unsignedTinyInteger('rating');
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_26_000002_create_moderation_tables.php'))->up();
        (require database_path('migrations/2026_12_03_000001_add_contact_to_jobs_table.php'))->up();
        (require database_path('migrations/2026_12_04_000001_create_products_tables.php'))->up();
        (require database_path('migrations/2026_12_07_000001_add_reason_to_product_orders_table.php'))->up();

        $this->admin = User::create(['name' => 'مشرف', 'user_type' => 'admin']);
        $this->admin->roles()->attach(Role::create(['name' => 'admin']));
    }

    public function test_admin_can_list_users(): void
    {
        User::create(['name' => 'مزارع', 'user_type' => 'farmer']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/users?query=مزارع')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'مزارع');
    }

    public function test_admin_can_create_update_and_delete_job(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/jobs', [
                'title' => 'مهندس ري',
                'description' => 'عمل ميداني',
                'contact_phone' => '01000000000',
                'contact_email' => 'jobs@example.com',
            ])
            ->assertCreated()
            ->assertJsonPath('title', 'مهندس ري')
            ->assertJsonPath('contact_phone', '01000000000')
            ->assertJsonPath('contact_email', 'jobs@example.com');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/admin/jobs/1', ['title' => 'مهندس ري أول'])
            ->assertOk()
            ->assertJsonPath('title', 'مهندس ري أول');

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson('/api/admin/jobs/1')
            ->assertOk();
    }

    public function test_admin_can_manage_products_and_orders(): void
    {
        $seller = User::create(['name' => 'مهندس', 'firebase_uid' => uniqid('seller-'), 'user_type' => 'salesEngineer']);
        $shop = User::create(['name' => 'محل', 'firebase_uid' => uniqid('shop-'), 'user_type' => 'shop']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/products', ['seller_id' => $seller->id, 'name' => 'سماد'])
            ->assertCreated()
            ->assertJsonPath('name', 'سماد');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/product-orders', [
                'product_id' => 1,
                'user_id' => $shop->id,
                'quantity' => 4,
                'status' => 'rejected',
                'reason' => 'غير متوفر',
            ])
            ->assertCreated()
            ->assertJsonPath('quantity', 4)
            ->assertJsonPath('reason', 'غير متوفر');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products?query=سماد')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'سماد');
    }
}
