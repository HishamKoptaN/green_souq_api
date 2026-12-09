<?php

namespace App\Features\Posts\Present\Controllers;

use App\Features\Posts\Data\Supabase\SupabasePostsRepository;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LikesController
{
    public function store(Request $request, SupabasePostsRepository $supabase)
    {
        if (SupabasePostsRepository::enabled()) {
            $validated = $request->validate([
                'likeable_id' => ['required', 'integer'],
                'likeable_type' => ['nullable', 'string'],
            ]);
            if (($validated['likeable_type'] ?? 'social') !== 'social') {
                abort(422, 'Supabase likes support social posts only.');
            }
            $supabase->toggleLike((int) $validated['likeable_id'], (int) $request->user()->id);

            return successRes();
        }

        $modelClass = Relation::getMorphedModel($request['likeable_type']);
        $targetEntity = $modelClass::findOrFail($request['likeable_id']);
        if (method_exists($targetEntity, 'isDirectShare') && $targetEntity->isDirectShare() && $targetEntity->parent_id) {
            $targetEntity = $modelClass::find($targetEntity->parent_id) ?? $targetEntity;
        }
        $user = $request->user();
        $isLiked = DB::transaction(function () use ($targetEntity, $user) {
            $like = $targetEntity->likes()->where('user_id', $user->id)->first();
            if ($like) {
                $like->delete();
                $targetEntity->decrement('likes_count');

                return false;
            }
            $targetEntity->likes()->create([
                'user_id' => $user->id,
            ]);
            $targetEntity->increment('likes_count');

            return true;
        });

        return successRes();
    }
}
