<?php

namespace App\Features\Posts\Data\Supabase;

use App\Features\Users\Data\Models\User;

final class SupabasePostsRepository
{
    public function __construct(private readonly SupabasePostsClient $client) {}

    public static function enabled(): bool
    {
        return config('posts.driver') === 'supabase';
    }

    public function index(User $user, int $page = 1, ?string $type = null, ?int $userId = null): array
    {
        $page = max(1, $page);
        $perPage = 5;
        $query = [
            'select' => '*',
            'order' => 'created_at.desc,id.desc',
            'limit' => $perPage,
            'offset' => ($page - 1) * $perPage,
        ];
        if ($userId !== null) {
            $query['user_id'] = 'eq.'.$userId;
        } elseif ($type === 'me') {
            $query['user_id'] = 'eq.'.$user->id;
        }

        $response = $this->client->request('GET', 'supabase_posts', $query, null, ['Prefer' => 'count=exact']);
        $posts = $response->json();
        $posts = is_array($posts) ? $posts : [];
        $ids = array_values(array_unique(array_map(fn (array $post) => (int) $post['id'], $posts)));
        $likedIds = [];
        $authors = collect();

        if ($ids !== []) {
            $authorIds = array_values(array_unique(array_map(fn (array $post) => (int) $post['user_id'], $posts)));
            $authors = User::query()->whereIn('id', $authorIds)->get()->keyBy('id');
            $likedResponse = $this->client->request('GET', 'supabase_post_likes', [
                'select' => 'post_id',
                'user_id' => 'eq.'.$user->id,
                'post_id' => 'in.('.implode(',', $ids).')',
            ]);
            foreach ($likedResponse->json() ?? [] as $like) {
                $likedIds[(int) $like['post_id']] = true;
            }
        }

        $data = array_map(fn (array $post) => $this->formatPost(
            $post,
            isset($likedIds[(int) $post['id']]),
            $authors->get((int) $post['user_id']),
        ), $posts);
        $total = $this->totalFromContentRange((string) $response->header('Content-Range')) ?? count($posts);

        return [
            'data' => $data,
            'meta' => [
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
                'current_page' => $page,
                'per_page' => $perPage,
                'has_next_page' => $page * $perPage < $total,
                'has_previous_page' => $page > 1,
            ],
        ];
    }

    public function store(User $user, ?string $content, array $media = []): array
    {
        $response = $this->client->request('POST', 'supabase_posts', [], [
            'user_id' => $user->id,
            'content' => $content ?? '',
            'media' => $media,
        ], ['Prefer' => 'return=representation']);
        $rows = $response->json();
        $post = is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : [];

        return $this->formatPost($post, false, $user);
    }

    public function toggleLike(int $postId, int $userId): bool
    {
        $response = $this->client->request('POST', 'rpc/toggle_supabase_post_like', [], [
            'p_post_id' => $postId,
            'p_user_id' => $userId,
        ]);

        return $response->json() === true;
    }

    public function delete(int $postId, int $userId): void
    {
        $response = $this->client->request('GET', 'supabase_posts', [
            'select' => 'id,user_id',
            'id' => 'eq.'.$postId,
            'limit' => 1,
        ]);
        $rows = $response->json();
        $post = is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
        abort_if($post === null, 404);
        abort_if((int) $post['user_id'] !== $userId, 403);

        $this->client->request('DELETE', 'supabase_posts', [
            'id' => 'eq.'.$postId,
            'user_id' => 'eq.'.$userId,
        ], null, ['Prefer' => 'return=minimal']);
    }

    public function formatPost(array $post, bool $isLiked = false, ?User $author = null): array
    {
        return SupabasePostFormatter::format($post, $isLiked, $author);
    }

    private function totalFromContentRange(string $contentRange): ?int
    {
        if (! str_contains($contentRange, '/')) {
            return null;
        }
        $total = substr($contentRange, strrpos($contentRange, '/') + 1);

        return $total === '*' ? null : (int) $total;
    }
}
