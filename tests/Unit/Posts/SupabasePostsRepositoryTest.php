<?php
namespace Tests\Unit\Posts;
use App\Features\Posts\Data\Supabase\SupabasePostFormatter;
use App\Features\Posts\Data\Supabase\SupabasePostsClient;
use App\Features\Posts\Data\Supabase\SupabasePostsRepository;
use App\Features\Users\Data\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
class SupabasePostsRepositoryTest extends TestCase
{
    private SupabasePostsRepository $repo;
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'posts.supabase.url' => 'https://supabase.test',
            'posts.supabase.secret_key' => 'test-secret',
        ]);
        $this->repo = new SupabasePostsRepository(new SupabasePostsClient());
    }
    public function test_formats_supabase_post_for_existing_flutter_shape(): void
    {
        $author = new User;
        $author->forceFill(['id' => 3, 'name' => 'مزارع', 'bio' => 'زراعة']);
        $post = SupabasePostFormatter::format([
            'id' => 9,
            'user_id' => 3,
            'content' => 'محتوى',
            'likes_count' => 2,
            'comments_count' => 4,
            'created_at' => '2026-12-09T00:00:00Z',
        ], true, $author);
        $this->assertSame(9, $post['id']);
        $this->assertSame('social', $post['type']);
        $this->assertSame(3, $post['author']['id']);
        $this->assertSame('مزارع', $post['author']['name']);
        $this->assertTrue($post['postable']['is_like']);
        $this->assertSame(4, $post['postable']['cmnts_count']);
    }
    public function test_store_creates_social_post_with_media(): void
    {
        Http::fake(fn () => Http::response([[
            'id' => 1, 'user_id' => 5, 'content' => 'مرحبا', 'media' => [], 'likes_count' => 0,
        ]], 201));
        $user = new User;
        $user->forceFill(['id' => 5, 'name' => 'صاحب']);
        $media = [['file_path' => 'posts/a.jpg', 'disk' => 'public']];
        $this->repo->store($user, 'مرحبا', $media);
        Http::assertSent(function (Request $request) use ($media): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://supabase.test/rest/v1/supabase_posts'
                && $request['user_id'] === 5
                && $request['content'] === 'مرحبا'
                && $request['media'] === $media
                && $request->hasHeader('apikey', 'test-secret')
                && $request->hasHeader('Prefer', 'return=representation');
        });
    }
    public function test_toggle_like_calls_atomic_supabase_rpc(): void
    {
        Http::fake(fn () => Http::response('true', 200, ['Content-Type' => 'application/json']));
        $this->assertTrue($this->repo->toggleLike(8, 3));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://supabase.test/rest/v1/rpc/toggle_supabase_post_like'
            && $request['p_post_id'] === 8 && $request['p_user_id'] === 3);
    }
    public function test_delete_removes_only_owner_post(): void
    {
        Http::fake(function (Request $request) {
            return $request->method() === 'GET'
                ? Http::response([['id' => 8, 'user_id' => 3]])
                : Http::response('', 204);
        });
        $this->repo->delete(8, 3);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && str_contains($request->url(), 'id=eq.8') && str_contains($request->url(), 'user_id=eq.3'));
    }
    public function test_delete_rejects_non_owner(): void
    {
        Http::fake(fn () => Http::response([['id' => 8, 'user_id' => 4]]));
        try {
            $this->repo->delete(8, 3);
            $this->fail('Expected non-owner deletion to be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }
}
