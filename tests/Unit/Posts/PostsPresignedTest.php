<?php

namespace Tests\Unit\Posts;

use App\Features\Posts\Present\Controllers\PostsController;
use App\Features\Storage\Data\Contracts\DirectUploadSignerInterface;
use App\Features\Users\Data\Models\User;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class PostsPresignedTest extends TestCase
{
    public function test_presigned_uses_existing_upload_signer_for_post_media(): void
    {
        $request = Request::create('/api/v1/user/posts/presigned', 'POST', ['extension' => 'jpg']);
        $user = new User;
        $user->forceFill(['id' => 7]);
        $request->setUserResolver(fn () => $user);
        $signer = Mockery::mock(DirectUploadSignerInterface::class);
        $signer->shouldReceive('generateSignature')
            ->once()
            ->andReturnUsing(function (string $folder, array $options): array {
                $this->assertSame('posts', $folder);
                $this->assertSame('jpg', $options['extension']);
                $this->assertStringStartsWith('7_', (string) $options['public_id']);

                return ['disk' => 'public', 'file_path' => 'posts/a.jpg'];
            });

        $response = (new PostsController)->presigned($request, $signer);

        $this->assertSame('posts/a.jpg', $response->getData(true)['file_path']);
    }
}
