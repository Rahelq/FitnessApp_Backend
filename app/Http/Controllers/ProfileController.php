<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\UserGoal;
use App\Services\ProfileService;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return response()->json($request->user()->load('profile'));
    }

    public function update(UpdateProfileRequest $request)
{
    $user = $request->user();

    // Update user info
    $user->fill($request->only(['first_name', 'last_name']))->save();

    // Update profile info
    $user->profile->fill($request->validated());
    $user->profile->save();

    // Recalculate calories on every profile update
    ProfileService::updateCurrentWeightAndCalories(
        $user,
        $user->profile->current_weight_kg
    );

    return response()->json($user->load('profile'));
}

}
