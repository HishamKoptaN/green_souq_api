<?php

namespace Tests\Feature\Posts;

use App\Features\Posts\Data\Models\Post;
use App\Features\Posts\Data\Models\SocialPost;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PostUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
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
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->text('content')->nullable();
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
        Schema::create('likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('likeable_type');
            $table->unsignedBigInteger('likeable_id');
            $table->timestamps();
        });
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('postable_type');
            $table->unsignedBigInteger('postable_id');
            $table->timestamps();
        });
    }

    public function test_owner_can_update_social_post_content(): void
    {
        $user = User::create(['name' => 'مزارع']);
        $social = SocialPost::create(['content' => 'النص القديم']);
        $post = Post::create([
            'user_id' => $user->id,
            'postable_type' => SocialPost::class,
            'postable_id' => $social->id,
        ]);

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/user/posts/{$post->id}", ['content' => 'النص الجديد'])
            ->assertOk();

        $this->assertSame('النص الجديد', $social->fresh()->content);
    }

    public function test_non_owner_cannot_update_post(): void
    {
        $owner = User::create(['name' => 'مالك']);
        $other = User::create(['name' => 'آخر']);
        $social = SocialPost::create(['content' => 'النص القديم']);
        $post = Post::create([
            'user_id' => $owner->id,
            'postable_type' => SocialPost::class,
            'postable_id' => $social->id,
        ]);

        $this->actingAs($other, 'sanctum')
            ->putJson("/api/user/posts/{$post->id}", ['content' => 'اختراق'])
            ->assertForbidden();

        $this->assertSame('النص القديم', $social->fresh()->content);
    }

    public function test_show_returns_a_single_post_by_id(): void
    {
        $user = User::create(['name' => 'مزارع']);
        $social = SocialPost::create(['content' => 'نص المنشور']);
        $post = Post::create([
            'user_id' => $user->id,
            'postable_type' => SocialPost::class,
            'postable_id' => $social->id,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/user/posts/{$post->id}")
            ->assertOk();
    }
}
