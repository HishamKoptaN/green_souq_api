<?php

namespace Tests\Feature\Products;

use App\Features\Products\Data\Models\Product;
use App\Features\Users\Data\Models\User;
use App\Features\Users\Domain\Enums\UserType;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('user_type')->nullable();
            $table->string('firebase_uid')->unique();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('avatar')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_04_000001_create_products_tables.php'))->up();
        Schema::create('notification_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('notification_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('fcm_token');
            $table->string('device_type')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('type')->nullable();
            $table->json('data')->nullable();
            $table->string('firebase_topic')->nullable();
            $table->string('firebase_token')->nullable();
            $table->string('firebase_message_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->string('target_type')->nullable();
            $table->string('target_value')->nullable();
            $table->string('priority')->nullable();
            $table->string('category')->nullable();
            $table->string('image_url')->nullable();
            $table->string('action_url')->nullable();
            $table->string('action_type')->nullable();
            $table->string('sender_type')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
    }

    public function test_sales_engineer_can_add_product_and_shop_can_order_quantity(): void
    {
        $engineer = User::create(['name' => 'Engineer', 'user_type' => UserType::SalesEngineer->value, 'firebase_uid' => uniqid('engineer-', true)]);
        $shop = User::create(['name' => 'Shop', 'user_type' => UserType::Shop->value, 'firebase_uid' => uniqid('shop-', true)]);

        $this->actingAs($engineer, 'sanctum')
            ->postJson('/api/user/products', [
                'name' => 'سماد',
                'description' => 'سماد عضوي',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('products', ['name' => 'سماد', 'seller_id' => $engineer->id]);

        $product = Product::firstOrFail();

        $this->actingAs($shop, 'sanctum')
            ->getJson('/api/user/products?user_id='.$engineer->id)
            ->assertOk()
            ->assertJsonPath('data.0.name', 'سماد');

        $this->actingAs($shop, 'sanctum')
            ->postJson('/api/user/products/'.$product->id.'/orders', ['quantity' => 5])
            ->assertCreated()
            ->assertJsonPath('data.quantity', 5);

        $this->assertDatabaseHas('product_orders', [
            'product_id' => $product->id,
            'user_id' => $shop->id,
            'quantity' => 5,
            'status' => 'requested',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $engineer->id,
            'type' => 'product_order',
        ]);
    }

    public function test_only_sales_engineer_can_add_products(): void
    {
        $shop = User::create(['name' => 'Shop', 'user_type' => UserType::Shop->value, 'firebase_uid' => uniqid('shop-', true)]);

        $this->actingAs($shop, 'sanctum')
            ->postJson('/api/user/products', ['name' => 'منتج'])
            ->assertForbidden();
    }

    public function test_seller_order_status_notifies_shop_owner(): void
    {
        $engineer = User::create(['name' => 'Engineer', 'user_type' => UserType::SalesEngineer->value, 'firebase_uid' => uniqid('engineer-', true)]);
        $shop = User::create(['name' => 'Shop', 'user_type' => UserType::Shop->value, 'firebase_uid' => uniqid('shop-', true)]);

        $this->actingAs($engineer, 'sanctum')->postJson('/api/user/products', ['name' => 'سماد'])->assertCreated();
        $product = Product::firstOrFail();
        $this->actingAs($shop, 'sanctum')->postJson('/api/user/products/'.$product->id.'/orders', ['quantity' => 2])->assertCreated();

        $this->actingAs($engineer, 'sanctum')
            ->postJson('/api/user/product-orders/1/status', ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $shop->id,
            'type' => 'product_order_status',
            'target_type' => \App\Features\Products\Data\Models\ProductOrder::class,
            'target_value' => '1',
        ]);
    }
}
