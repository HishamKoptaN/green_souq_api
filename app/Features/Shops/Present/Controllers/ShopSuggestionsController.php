<?php

namespace App\Features\Shops\Present\Controllers;

use App\Features\Shops\Data\Models\ShopSuggestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ShopSuggestionsController
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:50',
            'address' => 'sometimes|nullable|string|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $user = Auth::guard('sanctum')->user();
        $suggestion = ShopSuggestion::create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'address' => $data['address'] ?? null,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'suggested_by' => $user?->id,
        ]);

        return successRes($suggestion, 201);
    }

    public function index()
    {
        return successRes(ShopSuggestion::latest()->paginate(20));
    }
}
