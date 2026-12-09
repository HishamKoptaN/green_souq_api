<?php

namespace App\Features\Posts\Data\Supabase;

use App\Features\Users\Data\Models\User;

final class SupabasePostFormatter
{
    public static function format(array $post, bool $isLiked = false, ?User $author = null): array
    {
        $postId = (int) ($post['id'] ?? 0);
        $media = $post['media'] ?? [];
        if (is_string($media)) {
            $media = json_decode($media, true) ?? [];
        }

        return [
            'id' => $postId,
            'type' => 'social',
            'author' => [
                'id' => (int) ($post['user_id'] ?? $author?->id ?? 0),
                'type' => $author?->user_type,
                'name' => $author?->name,
                'bio' => $author?->bio,
                'avatar' => $author?->avatar,
                'is_following' => false,
            ],
            'postable' => [
                'id' => $postId,
                'content' => (string) ($post['content'] ?? ''),
                'is_like' => $isLiked,
                'likes_count' => (int) ($post['likes_count'] ?? 0),
                'cmnts_count' => (int) ($post['comments_count'] ?? 0),
                'comments_count' => (int) ($post['comments_count'] ?? 0),
                'shares_count' => (int) ($post['shares_count'] ?? 0),
            ],
            'media' => is_array($media) ? $media : [],
            'created_at' => $post['created_at'] ?? null,
        ];
    }
}
