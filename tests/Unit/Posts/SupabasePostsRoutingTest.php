<?php

namespace Tests\Unit\Posts;

use App\Features\Posts\Actions\CreatePostAction;
use App\Features\Posts\Data\Supabase\SupabasePostsClient;
use App\Features\Posts\Data\Supabase\SupabasePostsRepository;
use App\Features\Posts\Present\Controllers\LikesController;
use App\Features\Posts\Present\Controllers\PostsController;
use App\Features\Posts\Requests\StorePostRequest;
use App\Features\Users\Data\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class SupabasePostsRoutingTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = new User;
        $this->user->forceFill(['id' => 3, 'name' => 'زائر']);
        Auth::guard('sanctum')->setUser($this->user);
        config([
            'posts.driver' => 'supabase',
            'posts.supabase.url' => 'https://supabase.test',
            'posts.supabase.secret_key' => 'test-secret',
        ]);
    }

    public function test_index_forwards_filters_pagination_and_meta(): void
    {
        Http::fake(fn () => Http::response([], 200, ['Content-Range' => '0-4/12']));
        $request = Request::create('/api/v1/user/posts', 'GET', [
            'page' => 2, 'type' => 'me', 'user_id' => 3,
        ]);
        $repo = new SupabasePostsRepository(new SupabasePostsClient);

        $response = (new PostsController)->index($request, $repo);
        $payload = $response->getData(true);

        $this->assertSame(12, $payload['meta']['total']);
        $this->assertSame(3, $payload['meta']['total_pages']);
        $this->assertTrue($payload['meta']['has_next_page']);
        Http::assertSent(function (\Illuminate\Http\Client\Request $sent): bool {
            return str_contains($sent->url(), 'limit=5')
                && str_contains($sent->url(), 'offset=5')
                && str_contains($sent->url(), 'user_id=eq.3');
        });
    }

    public function test_store_accepts_social_post_and_existing_media(): void
    {
        Http::fake(fn () => Http::response([[
            'id' => 10, 'user_id' => 3, 'content' => 'مرحبا', 'media' => [],
        ]], 201));
        $request = Mockery::mock(StorePostRequest::class);
        $request->shouldReceive('validated')->once()->andReturn([
            'type' => 'social', 'content' => 'مرحبا',
            'media' => [['file_path' => 'posts/a.jpg', 'disk' => 'public']],
        ]);

        $response = (new PostsController)->store(
            $request,
            Mockery::mock(CreatePostAction::class),
            new SupabasePostsRepository(new SupabasePostsClient),
        );

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(10, $response->getData(true)['id']);
    }

    public function test_store_rejects_non_social_supabase_post(): void
    {
        $request = Mockery::mock(StorePostRequest::class);
        $request->shouldReceive('validated')->once()->andReturn(['type' => 'event', 'content' => 'x']);

        $this->expectException(ValidationException::class);
        (new PostsController)->store(
            $request,
            Mockery::mock(CreatePostAction::class),
            new SupabasePostsRepository(new SupabasePostsClient),
        );
    }

    public function test_like_targets_social_post_and_flutter_likeable_id(): void
    {
        Http::fake(fn () => Http::response('true', 200, ['Content-Type' => 'application/json']));
        $request = Request::create('/api/v1/user/likes', 'POST', [
            'likeable_id' => 9, 'likeable_type' => 'social',
        ]);
        $request->setUserResolver(fn () => $this->user);

        (new LikesController)->store(
            $request,
            new SupabasePostsRepository(new SupabasePostsClient),
        );

        Http::assertSent(fn (\Illuminate\Http\Client\Request $sent): bool => str_ends_with($sent->url(), '/rest/v1/rpc/toggle_supabase_post_like')
            && $sent['p_post_id'] === 9 && $sent['p_user_id'] === 3);
    }

    public function test_laravel_remains_the_default_driver(): void
    {
        config(['posts.driver' => 'laravel']);
        $this->assertFalse(SupabasePostsRepository::enabled());
        config(['posts.driver' => 'supabase']);
        $this->assertTrue(SupabasePostsRepository::enabled());
    }
}
