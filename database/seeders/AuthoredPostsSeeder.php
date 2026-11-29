<?php

namespace Database\Seeders;

use App\Features\Posts\Data\Models\Post;
use App\Features\Posts\Data\Models\SocialPost;
use App\Features\Users\Data\Models\User;
use Illuminate\Database\Seeder;

class AuthoredPostsSeeder extends Seeder
{
    private const NAMES = [
        'farmer' => 'مزارع السوق الأخضر',
        'shop' => 'متجر السوق الأخضر',
        'salesEngineer' => 'مهندس السوق الأخضر',
        'agriculturalToolsMerchant' => 'تاجر الأدوات الزراعية بالسوق الأخضر',
    ];

    public function run(): void
    {
        foreach ([1, 2, 3, 4] as $part) {
            $path = __DIR__ . "/data/authored-posts-{$part}.json";
            $payload = json_decode(file_get_contents($path), true);

            foreach ($payload['posts'] as $item) {
                $type = $item['type'];
                $user = User::firstOrCreate(
                    ['firebase_uid' => 'authored-' . $type],
                    [
                        'name' => self::NAMES[$type],
                        'user_type' => $type,
                    ]
                );

                $socialPost = SocialPost::firstOrCreate(
                    ['content' => $item['content']]
                );

                Post::firstOrCreate([
                    'user_id' => $user->id,
                    'postable_type' => 'social',
                    'postable_id' => $socialPost->id,
                ]);
            }
        }
    }
}
