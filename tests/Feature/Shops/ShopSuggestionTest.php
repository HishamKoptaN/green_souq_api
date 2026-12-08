<?php

namespace Tests\Feature\Shops;

use App\Features\Shops\Data\Models\ShopSuggestion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShopSuggestionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_03_000002_create_shop_suggestions_table.php'))->up();
    }

    public function test_guest_can_suggest_a_shop_location(): void
    {
        $this->postJson('/api/user/shops/suggestions', [
            'name' => 'محل أدوية زراعية',
            'phone' => '01000000000',
            'address' => 'شارع الجيش',
            'latitude' => 30.1,
            'longitude' => 31.2,
        ])->assertCreated();

        $this->assertDatabaseHas('shop_suggestions', [
            'name' => 'محل أدوية زراعية',
            'phone' => '01000000000',
            'suggested_by' => null,
        ]);
    }

    public function test_suggestion_requires_location(): void
    {
        $this->postJson('/api/user/shops/suggestions', [
            'name' => 'محل',
            'phone' => '01000000000',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }
}
