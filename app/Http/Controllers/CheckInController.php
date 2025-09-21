<?php

// namespace App\Http\Controllers;

// use App\Models\CheckIn;
// use Illuminate\Http\Request;
// use Carbon\Carbon;

// class CheckInController extends Controller
// {
//     public function index(Request $request)
//     {
//         return $request->user()->checkIns()->latest('date')->get();
//     }

//     public function store(Request $request)
//     {
//         $validated = $request->validate([
//             'weight' => 'required|numeric|min:20|max:1000',
//             'unit'   => 'required|in:kg,lbs',
//             'date'   => 'nullable|date', // <-- add optional date
//         ]);

//         // Convert to kg if needed
//         $weightKg = $validated['unit'] === 'lbs'
//             ? $validated['weight'] * 0.453592  // lbs → kg
//             : $validated['weight'];

//         $user = $request->user();

//         // Use provided date or today
//         $checkInDate = $validated['date'] ?? now()->toDateString();

//         // Save check-in
//         $checkIn = $user->checkIns()->create([
//             'weight_kg' => $weightKg,
//             'date' => now()->toDateString(), // automatically sets today’s date
//         ]);


//         // Update profile current weight
//         $user->profile->current_weight_kg = $weightKg;
//         $user->profile->save();

//         return response()->json([
//             'message' => 'Check-in recorded',
//             'check_in' => $checkIn,
//         ], 201);
//     }
// }








namespace App\Http\Controllers;

use App\Services\ProfileService;
use Illuminate\Http\Request;

class CheckInController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()
            ->checkIns()
            ->latest('date')
            ->get();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'weight' => 'required|numeric|min:20|max:1000',
            'unit'   => 'required|in:kg,lbs',
            'date'   => 'nullable|date',
        ]);

        // Convert to kg if needed (keeps prior conversion)
        $weightKg = $validated['unit'] === 'lbs'
            ? $validated['weight'] * 0.453592
            : $validated['weight'];

        $user = $request->user();

        // Use provided date or today
        $checkInDate = $validated['date'] ?? now()->toDateString();

        // Save check-in
        $checkIn = $user->checkIns()->create([
            'weight_kg' => $weightKg,
            'date'      => $checkInDate,
        ]);

        // Update profile + calories
        ProfileService::updateCurrentWeightAndCalories($user, $weightKg);

        // Get goal info
        $goalWeight = $user->profile->goal_weight_kg ?? null;
        $weeklyChange = $user->goals()
            ->where('category', 'weight')
            ->value('weekly_change_kg');

        // Default response fields
        $goalReached = false;
        $goalSurpassed = false;
        $goalMessage = null;
        $surpassedByKg = 0.0;

        // Only evaluate if we have both a goal and a weekly change
        if ($goalWeight !== null && $weeklyChange !== null) {

            // tolerance in kg (within this margin counts as "reached")
            $toleranceKg = 5.0;

            if ($weeklyChange < 0) { // user is losing weight
                if ($weightKg <= $goalWeight && $weightKg >= $goalWeight - $toleranceKg) {
                    $goalReached = true;
                    $goalMessage = 'Congratulations — you reached your weight goal (within tolerance).';
                } elseif ($weightKg < $goalWeight - $toleranceKg) {
                    $goalSurpassed = true;
                    $surpassedByKg = round($goalWeight - $weightKg, 2); // positive number
                    $goalMessage = "You passed your goal by {$surpassedByKg} kg. Do you want guidance to gain back to your target?";
                } else {
                    // not reached yet
                    $goalMessage = 'Keep going — you are still above your target weight.';
                }
            } elseif ($weeklyChange > 0) { // user is gaining weight
                if ($weightKg >= $goalWeight && $weightKg <= $goalWeight + $toleranceKg) {
                    $goalReached = true;
                    $goalMessage = 'Great — you reached your weight goal (within tolerance).';
                } elseif ($weightKg > $goalWeight + $toleranceKg) {
                    $goalSurpassed = true;
                    $surpassedByKg = round($weightKg - $goalWeight, 2); // positive number
                    $goalMessage = "You passed your goal by {$surpassedByKg} kg. Do you want guidance to reduce some weight to return to your target?";
                } else {
                    // not reached yet
                    $goalMessage = 'Keep going — you are still below your target weight.';
                }
            } else { // maintain (weeklyChange == 0)
                $diff = round(abs($weightKg - $goalWeight), 2);
                if ($diff <= $toleranceKg) {
                    $goalReached = true;
                    $goalMessage = 'You are within the maintenance range of your target weight.';
                } else {
                    $goalSurpassed = true;
                    $surpassedByKg = $diff;
                    $goalMessage = "You are {$surpassedByKg} kg away from your maintenance target. Do you want help to return to your target?";
                }
            }
        }

        return response()->json([
            'message'        => 'Check-in recorded',
            'check_in'       => $checkIn,
            'goal_reached'   => $goalReached,
            'goal_surpassed' => $goalSurpassed,
            'goal_message'   => $goalMessage,
            'surpassed_by_kg' => $surpassedByKg,
        ], 201);
    }
}
