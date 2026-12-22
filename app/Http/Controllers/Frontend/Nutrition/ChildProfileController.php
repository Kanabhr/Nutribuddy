<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\CreateChildProfileRequest;
use App\Models\DietSubscription;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\DietPlan;
use App\Services\Nutrition\ChildDataPortabilityService;
use App\Services\Nutrition\ChildProfileService;
use App\Services\Nutrition\DietChartDisplayService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChildProfileController extends Controller
{
    /**
     * Gap categories as stored by the diet engine, with their sort rank, the CSS
     * class the profile page already styles, and the badge text.
     */
    private const GAP_BADGES = [
        'Critical gap' => [0, 'crit', 'Critical'],
        'Significant gap' => [1, 'gap', 'Gap'],
        'Partial gap' => [2, 'part', 'Partial'],
        'Met' => [3, 'met', 'Met'],
    ];

    public function userPanelShow(Request $request, DietChartDisplayService $chartDisplay)
    {
        $children = $request->user()->children()->latest()->get();
        $selectedChildId = $request->integer('child_id');
        $child = $selectedChildId
            ? ($children->firstWhere('id', $selectedChildId) ?: $children->first())
            : $children->first();

        if (!$child) {
            return view('frontend.nutrition.child-profile.profile', [
                'children' => $children,
                'child' => null,
                'dietPlan' => null,
                'latestPlan' => null,
                'assessment' => null,
                'subscription' => null,
                'nutrientGaps' => [],
                'routineSupplements' => collect(),
            ]);
        }

        $assessment = $child->assessments()->latest()->first();

        // The family only sees active + approved plans (same rule as the nutrition
        // and meal-plan pages). A chart still under review shows no gaps here.
        $dietPlan = DietPlan::whereHas('assessment', fn($query) => $query->where('child_id', $child->id))
            ->where('status', 'active')
            ->where('review_status', 'approved')
            ->latest()
            ->first();
        $latestPlan = $dietPlan ?: DietPlan::whereHas('assessment', fn($query) => $query->where('child_id', $child->id))
            ->latest()
            ->first();
        $nutrientGaps = $this->nutrientGapRows($dietPlan);

        $subscription = DietSubscription::with('subscriptionPlan')
            ->where('child_id', $child->id)->where('payment_status', 'paid')->latest()->first();

        $routineSupplements = $chartDisplay->resolveRecommendedSupplements($dietPlan);

        return view(
            'frontend.nutrition.child-profile.profile',
            compact('children', 'child', 'dietPlan', 'latestPlan', 'assessment', 'subscription', 'nutrientGaps', 'routineSupplements')
        );
    }

    /**
     * The child's own nutrient gaps from the approved plan, most serious first.
     * Returns an empty array when there is no approved plan or no gap data.
     *
     * @return array<int, array{label: string, class: string, badge: string, percent: float}>
     */
    private function nutrientGapRows(?DietPlan $dietPlan): array
    {
        if (!$dietPlan) {
            return [];
        }

        $planData = $dietPlan->plan_data;
        if (is_string($planData)) {
            $planData = json_decode($planData, true);
        }
        $gaps = DietChartDisplayService::summarizeGaps(is_array($planData) ? ($planData['nutrient_gaps'] ?? []) : []);

        $rows = [];
        foreach ($gaps as $nutrient => $gap) {
            if (!is_array($gap)) {
                continue;
            }

            $category = (string) ($gap['gap_category'] ?? '');
            [$rank, $class, $badge] = self::GAP_BADGES[$category] ?? [4, 'part', $category !== '' ? $category : 'Unknown'];

            $rows[] = [
                'rank' => $rank,
                'label' => (string) Str::of((string) $nutrient)
                    ->replaceMatches('/_(kcal|mg|g|mcg|ug|iu)$/i', '')
                    ->replace('_', ' ')
                    ->title(),
                'class' => $class,
                'badge' => $badge,
                'percent' => round((float) ($gap['adequacy_percent'] ?? 0), 1),
            ];
        }

        usort($rows, fn($a, $b) => [$a['rank'], $a['label']] <=> [$b['rank'], $b['label']]);

        return array_map(fn($row) => array_diff_key($row, ['rank' => true]), $rows);
    }

    public function create()
    {
        return redirect()->route('child-profile');
    }

    public function store(CreateChildProfileRequest $request, ChildProfileService $profiles): JsonResponse
    {
        try {
            ['child' => $child, 'assessment' => $assessment] = $profiles->createProfile(
                $request->user(),
                $request->validated()
            );

            return response()->json([
                'success' => true,
                'message' => 'Child profile created successfully!',
                'child_id' => $child->id,
                'assessment_id' => $assessment->id,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Child profile creation failed.', ['user_id' => $request->user()->id, 'exception' => $exception]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create the profile. Please try again.',
            ], 500);
        }
    }

    public function exportData(Request $request, Child $child, ChildDataPortabilityService $portability)
    {
        abort_unless($child->user_id === $request->user()->id, 403);

        $file = 'NutriBuddy-'.(Str::slug((string) $child->name) ?: 'child-'.$child->id).'-Health-Data.pdf';
        $pdf = Pdf::loadView('pdf.child-health-data', $portability->buildParentReport($child))
            ->setPaper('a4')
            ->download($file);

        $portability->logParentReport($child, $request->user());
        $pdf->headers->set('Cache-Control', 'no-store, private');

        return $pdf;
    }

    public function update(Request $request, Child $child)
    {
        abort_unless($child->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sex' => ['required', 'in:boy,girl'],
            'dob' => ['required', 'date', 'before_or_equal:today'],
            'current_weight_kg' => ['nullable', 'numeric', 'min:3', 'max:200'],
            'current_height_cm' => ['nullable', 'numeric', 'min:40', 'max:230'],
        ]);

        $child->update([
            'name' => trim($validated['name']),
            'sex' => $validated['sex'],
            'dob' => $validated['dob'],
        ]);

        $assessment = $child->assessments()->latest()->first();
        if ($assessment) {
            $assessmentUpdates = [];

            if (array_key_exists('current_weight_kg', $validated) && $validated['current_weight_kg'] !== null && $validated['current_weight_kg'] !== '') {
                $assessmentUpdates['current_weight_kg'] = (float) $validated['current_weight_kg'];
            }
            if (array_key_exists('current_height_cm', $validated) && $validated['current_height_cm'] !== null && $validated['current_height_cm'] !== '') {
                $assessmentUpdates['current_height_cm'] = (float) $validated['current_height_cm'];
            }

            if ($assessmentUpdates !== []) {
                $weight = $assessmentUpdates['current_weight_kg'] ?? $assessment->current_weight_kg;
                $height = $assessmentUpdates['current_height_cm'] ?? $assessment->current_height_cm;
                if ($weight > 0 && $height > 0) {
                    $assessmentUpdates['bmi'] = round($weight / (($height / 100) ** 2), 2);
                }
                $assessment->update($assessmentUpdates);
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Child profile updated successfully.',
            ]);
        }

        return redirect()
            ->route('child-profile', ['child_id' => $child->id])
            ->with('success', 'Child profile updated successfully.');
    }
}