<?php

namespace App\Features\Posts\Present\Controllers;

use App\Features\Posts\Actions\CreatePostAction;
use App\Features\Posts\Data\Models\Post;
use App\Features\Posts\Data\Models\SocialPost;
use App\Features\Posts\Data\Supabase\SupabasePostsRepository;
use App\Features\Posts\DTOs\CreatePostDTO;
use App\Features\Posts\Present\Resources\PostResource;
use App\Features\Posts\Requests\StorePostRequest;
use App\Features\Storage\Data\Contracts\DirectUploadSignerInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PostsController
{
    public function index(Request $request, SupabasePostsRepository $supabase)
    {
        $user = Auth::guard('sanctum')->user();
        if (SupabasePostsRepository::enabled()) {
            return response()->json($supabase->index(
                $user,
                max(1, (int) $request->query('page', 1)),
                $request->query('type'),
                $request->has('user_id') ? (int) $request->query('user_id') : null,
            ));
        }

        $query = Post::with(['author', 'postable'])->latest();
        if ($request->has('user_id')) {
            $targetUserId = $request->query('user_id');
            if ((int) $targetUserId === $user->id) {
                $query->where('user_id', $user->id);
            } else {
                $query->where('user_id', $targetUserId);
            }
        } elseif ($request->query('type') === 'me') {
            $query->where('user_id', $user->id);
        }

        return paginateRes($query->paginate(5), PostResource::class);
    }

    public function show(string $post)
    {
        $model = Post::with(['author', 'postable'])->findOrFail($post);

        return new PostResource($model);
    }

    public function update(Request $request, string $post): JsonResponse
    {
        $user = Auth::guard('sanctum')->user();
        $postModel = Post::findOrFail($post);
        abort_if(! $user || (int) $postModel->user_id !== (int) $user->id, 403);

        $data = $request->validate([
            'content' => 'sometimes|string|max:5000',
        ]);

        if ($postModel->postable instanceof SocialPost && array_key_exists('content', $data)) {
            $postModel->postable->update(['content' => $data['content']]);
        }

        return response()->json(
            new PostResource($postModel->fresh(['author', 'postable'])),
            200,
        );
    }

    public function presigned(Request $request, DirectUploadSignerInterface $signer)
    {
        $validated = $request->validate(['extension' => ['required', 'string', 'max:10']]);

        return response()->json($signer->generateSignature('posts', [
            'public_id' => $request->user()?->id.'_'.time(),
            'extension' => $validated['extension'],
        ]));
    }

    public function store(
        StorePostRequest $request,
        CreatePostAction $action,
        SupabasePostsRepository $supabase,
    ): JsonResponse {
        if (SupabasePostsRepository::enabled()) {
            $validated = $request->validated();
            if (($validated['type'] ?? null) !== 'social') {
                throw ValidationException::withMessages(['type' => ['Supabase posts currently support social posts.']]);
            }
            $media = $validated['media'] ?? [];
            if (! is_array($media)) {
                throw ValidationException::withMessages(['media' => ['The media field must be an array.']]);
            }

            return response()->json($supabase->store(
                Auth::guard('sanctum')->user(),
                $validated['content'] ?? null,
                $media,
            ), 201);
        }

        return response()->json(
            new PostResource(
                $action->execute(
                    CreatePostDTO::fromRequest(
                        $request->validated(),
                        Auth::guard('sanctum')->user()->id,
                    ),
                ),
            ),
            201,
        );
    }

    public function destroy(string $post, SupabasePostsRepository $supabase): JsonResponse
    {
        if (! SupabasePostsRepository::enabled()) {
            abort(501, 'Delete posts is currently available only for the Supabase driver.');
        }
        $supabase->delete((int) $post, (int) Auth::guard('sanctum')->user()->id);

        return response()->json(['message' => 'ok']);
    }
}
