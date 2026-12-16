<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\StoreChildCheckInRequest;
use App\Models\Nutrition\Child;
use App\Services\Nutrition\MealLoggingService;
use App\Services\Nutrition\NutritionPageService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChildCheckInController extends Controller
{
    public function __construct(private readonly MealLoggingService $mealLogging) {}

    public function create(Request $request, NutritionPageService $nutritionPages): View
    {
        $requestedChildId = $request->query('child_id');
        $selection = $nutritionPages->resolveChildSelection((int) $request->user()->id, $requestedChildId);
        $children = $selection['children'];

        if ($requestedChildId !== null) {
            $child = $selection['child'];
            abort_unless($child, 404);
        } else {
            $child = $selection['child'] ?? $children->first();
        }

        $latestAssessment = $child?->assessments()->latest('id')->first();
        $latestCheckIn = $child
            ? $child->checkIns()->with('assessment')->latest()->latest('id')->first()
            : null;
        $checkIns = $child
            ? $child->checkIns()->with('assessment')->latest()->latest('id')->paginate(10)->withQueryString()
            : collect();
        $baselineAt = $latestCheckIn?->created_at ?? $child?->assessments()->orderBy('id')->value('created_at');
        $daysSinceCheckIn = $baselineAt ? (int) \Carbon\Carbon::parse($baselineAt)->diffInDays(now()) : 0;
        $checkInDue = $daysSinceCheckIn >= 90;

        return view('frontend.nutrition.check-in', compact('children', 'child', 'latestAssessment', 'checkIns', 'latestCheckIn', 'daysSinceCheckIn', 'checkInDue'));
    }

    public function saveCheckIn(StoreChildCheckInRequest $request)
    {
        try {
            $data = $request->validated();

            $user = Auth::user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
            }

            $child = Child::where('id', $data['child_id'])
                ->where('user_id', $user->id)
                ->first();

            if (!$child) {
                return response()->json(['success' => false, 'message' => 'Child not found'], 403);
            }

            $lastAssessment = $child->assessments()->latest()->first();

            if (!$lastAssessment) {
                return response()->json(['success' => false, 'message' => 'No previous assessment found'], 404);
            }

            $checkIn = $this->mealLogging->saveCheckIn($lastAssessment, $data);
            $newAssessment = $checkIn->assessment;

            return response()->json([
                'success' => true,
                'message' => 'Check-in saved successfully!',
                'assessment_id' => $newAssessment->id,
                'check_in_id' => $checkIn->id,
                'current_weight' => $newAssessment->current_weight_kg,
                'current_height' => $newAssessment->current_height_cm,
                'bmi' => $newAssessment->bmi,
            ]);

        } catch (\Exception $e) {
            Log::error('Check-In Save Error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error saving check-in'], 500);
        }
    }

}
