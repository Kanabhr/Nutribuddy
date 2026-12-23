<?php

namespace App\Services\Nutrition;

use App\Models\DietSubscription;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildDataDeletionRequest;
use App\Models\Nutrition\ParentalConsent;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\NutritionLead;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Payments\CashfreeSubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class ChildDataPortabilityService
{
    public function __construct(private readonly NutritionAccessService $accessLogs) {}

    /** @return array<string, mixed> */
    public function buildExportPayload(Child $child): array
    {
        $child->load([
            'user:id,name,email,phone',
            'parentalConsents',
            'assessments.answers.question:id,sort_order,question,section',
            'assessments.clinicalFlags',
            'assessments.dietPlans.meals.items.food:id,dish_name',
            'assessments.labReports',
            'assessments.supplements',
            'checkIns',
            'dietSubscriptions.subscriptionPlan:id,name,slug',
        ]);

        return [
            'exported_at' => now()->toIso8601String(),
            'parent' => [
                'id' => $child->user?->id,
                'name' => $child->user?->name,
                'email' => $child->user?->email,
                'phone' => $child->user?->phone,
            ],
            'child' => [
                'id' => $child->id,
                'name' => $child->name,
                'dob' => $child->dob?->toDateString(),
                'sex' => $child->sex,
                'created_at' => $child->created_at?->toIso8601String(),
            ],
            'parental_consents' => $child->parentalConsents->map(fn (ParentalConsent $consent) => [
                'scope' => $consent->scope,
                'consent_version' => $consent->consent_version,
                'consent_text' => $consent->consent_text,
                'consented_at' => $consent->consented_at?->toIso8601String(),
                'withdrawn_at' => $consent->withdrawn_at?->toIso8601String(),
                'ip_address' => $consent->ip_address,
            ])->values()->all(),
            'assessments' => $child->assessments->map(fn ($assessment) => [
                'id' => $assessment->id,
                'model_level' => $assessment->model_level,
                'current_weight_kg' => $assessment->current_weight_kg,
                'current_height_cm' => $assessment->current_height_cm,
                'bmi' => $assessment->bmi,
                'diet_type' => $assessment->diet_type,
                'allergies' => $assessment->allergies,
                'region' => $assessment->region,
                'medical_condition' => $assessment->medical_condition,
                'created_at' => $assessment->created_at?->toIso8601String(),
                'answers' => $assessment->answers->map(fn ($ans) => [
                    'question_id' => $ans->question_id,
                    'question' => $ans->question?->question,
                    'section' => $ans->question?->section,
                    'answer' => $ans->answer_value,
                ])->values()->all(),
                'clinical_flags' => $assessment->clinicalFlags->map(fn ($f) => [
                    'flag_name' => $f->flag_name,
                    'priority' => $f->priority,
                ])->values()->all(),
                'diet_plans' => $assessment->dietPlans->map(fn ($plan) => [
                    'id' => $plan->id,
                    'version' => $plan->version,
                    'status' => $plan->status,
                    'review_status' => $plan->review_status,
                    'created_at' => $plan->created_at?->toIso8601String(),
                    'meals' => $plan->meals->map(fn ($meal) => [
                        'day_index' => $meal->day_index,
                        'meal_slot' => $meal->meal_slot,
                        'foods' => $meal->items->map(fn ($i) => [
                            'food_name' => $i->food?->dish_name ?? $i->food?->food_name,
                            'portion_size' => $i->portion_size,
                        ])->values()->all(),
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
            'check_ins' => $child->checkIns->map(fn ($ci) => [
                'id' => $ci->id,
                'weight_kg' => $ci->weight_kg,
                'height_cm' => $ci->height_cm,
                'created_at' => $ci->created_at?->toIso8601String(),
            ])->values()->all(),
            'subscriptions' => $child->dietSubscriptions->map(fn (DietSubscription $sub) => [
                'id' => $sub->id,
                'plan' => $sub->subscriptionPlan?->name ?? $sub->model,
                'status' => $sub->status,
                'payment_status' => $sub->payment_status,
                'amount_paid' => (float) $sub->amount_paid,
                'starts_at' => $sub->starts_at?->toIso8601String(),
                'expires_at' => $sub->expires_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Generates a temporary downloadable ZIP archive containing JSON data and any private Q31 blood report attachments.
     *
     * @return array{path: string, filename: string, mime: string}
     */
    public function createExportArchive(Child $child, User $actor, string $guard = 'web'): array
    {
        $payload = $this->buildExportPayload($child);
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $safeChildName = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $child->name) ?: 'child';

        $this->accessLogs->logAccess(
            'exported_child_data',
            'Child',
            $child->id,
            $child->id,
            $child->user_id,
            ['assessments_count' => count($payload['assessments'] ?? [])],
            $actor,
            $guard
        );

        if (class_exists(ZipArchive::class)) {
            $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'child-export-'.$child->id.'-'.uniqid().'.zip';
            $zip = new ZipArchive;
            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                $zip->addFromString('child-health-data.json', $json);

                $q31 = QuestionnaireQuestion::where('sort_order', 31)->first();
                if ($q31) {
                    foreach ($child->assessments as $assessment) {
                        $path = $assessment->answers->firstWhere('question_id', $q31->id)?->answer_value;
                        if (is_string($path) && $path !== '' && Storage::disk('local')->exists($path)) {
                            $zip->addFile(
                                Storage::disk('local')->path($path),
                                'blood-reports/assessment-'.$assessment->id.'-'.basename($path)
                            );
                        }
                    }
                }

                $zip->close();

                return [
                    'path' => $tmpPath,
                    'filename' => "NutriBuddy-{$safeChildName}-Health-Data.zip",
                    'mime' => 'application/zip',
                ];
            }
        }

        $tmpJson = sys_get_temp_dir().DIRECTORY_SEPARATOR.'child-export-'.$child->id.'-'.uniqid().'.json';
        file_put_contents($tmpJson, $json);

        return [
            'path' => $tmpJson,
            'filename' => "NutriBuddy-{$safeChildName}-Health-Data.json",
            'mime' => 'application/json',
        ];
    }

    /**
     * Data for the parent's PDF. Follows the family-view rule: only approved plans are listed, and internal
     * clinical flags, unreviewed plans, IP addresses and private file paths are left out.
     *
     * @return array<string, mixed>
     */
    public function buildParentReport(Child $child): array
    {
        $child->load([
            'user:id,name,email,phone',
            'parentalConsents',
            'assessments' => fn ($q) => $q->latest('id'),
            'assessments.answers.question:id,sort_order,question,section',
            'assessments.dietPlans' => fn ($q) => $q->where('review_status', 'approved')->latest('id'),
            'checkIns' => fn ($q) => $q->latest('id'),
            'dietSubscriptions' => fn ($q) => $q->latest('id'),
            'dietSubscriptions.subscriptionPlan:id,name,slug',
        ]);

        return [
            'child' => $child,
            'parent' => $child->user,
            'consent' => $child->parentalConsents->whereNull('withdrawn_at')->sortByDesc('consented_at')->first(),
            'assessments' => $child->assessments->map(fn ($assessment) => [
                'date' => $assessment->created_at,
                'details' => array_filter([
                    'Weight' => $assessment->current_weight_kg ? $assessment->current_weight_kg.' kg' : null,
                    'Height' => $assessment->current_height_cm ? $assessment->current_height_cm.' cm' : null,
                    'BMI' => $assessment->bmi,
                    'Diet type' => $this->plainText($assessment->diet_type),
                    'Region' => $this->plainText($assessment->region),
                    'Allergies' => $this->plainText($assessment->allergies),
                    'Medical condition' => $this->plainText($assessment->medical_condition),
                ], fn ($value) => $value !== null && $value !== ''),
                'sections' => $assessment->answers
                    ->filter(fn ($answer) => $answer->question !== null)
                    ->sortBy(fn ($answer) => $answer->question->sort_order)
                    ->map(fn ($answer) => [
                        'section' => $answer->question->section ?: 'Other',
                        'question' => $answer->question->question,
                        'answer' => (int) $answer->question->sort_order === 31
                            ? (filled($answer->answer_value) ? 'Blood report on file' : 'Not uploaded')
                            : ($this->plainText($answer->answer_value) ?: 'Not answered'),
                    ])
                    ->groupBy('section'),
                'approved_plans' => $assessment->dietPlans,
            ]),
            'checkIns' => $child->checkIns,
            'subscriptions' => $child->dietSubscriptions->whereIn('payment_status', ['paid', 'free']),
        ];
    }

    public function logParentReport(Child $child, User $actor): void
    {
        $this->accessLogs->logAccess('exported_child_data', 'Child', $child->id, $child->id, $child->user_id, ['format' => 'pdf'], $actor, 'web');
    }

    /** Flatten a stored answer (text, list, map or JSON string) into readable text. */
    private function plainText(mixed $value): string
    {
        if (is_string($value) && in_array($value[0] ?? '', ['[', '{'], true)) {
            $value = json_decode($value, true) ?? $value;
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            $isList = array_is_list($value);

            return collect($value)
                ->map(fn ($item, $key) => ($text = $this->plainText($item)) === '' ? '' : ($isList ? $text : Str::headline((string) $key).': '.$text))
                ->filter(fn (string $text) => $text !== '')
                ->implode(', ');
        }

        return trim((string) $value);
    }

    /**
     * Erases all child clinical/profile health data & local blood-report files while retaining GST billing invoice links (child_id = null).
     */
    public function eraseChildData(Child $child, User $actor, ?string $reason = null, string $guard = 'web'): ChildDataDeletionRequest
    {
        $childId = (int) $child->id;
        $parentUserId = (int) $child->user_id;
        $childName = (string) $child->name;

        $q31Id = QuestionnaireQuestion::where('sort_order', 31)->value('id');
        $bloodReportPaths = [];
        if ($q31Id) {
            $bloodReportPaths = $child->assessments()
                ->with(['answers' => fn ($q) => $q->where('question_id', $q31Id)])
                ->get()
                ->flatMap(fn ($a) => $a->answers->pluck('answer_value'))
                ->filter(fn ($p) => is_string($p) && $p !== '')
                ->values()
                ->all();
        }

        // Best-effort cancellation of active gateway AutoPay subscriptions linked to this child
        $activeSub = DietSubscription::query()
            ->where('child_id', $childId)
            ->whereIn('status', ['active', 'paused'])
            ->get();

        foreach ($activeSub as $dietSub) {
            $gwSub = $dietSub->razorpay_order_id
                ? Subscription::where('cashfree_subscription_id', $dietSub->razorpay_order_id)->first()
                : null;
            if ($gwSub) {
                try {
                    app(CashfreeSubscriptionService::class)->transitionDietSubscription($gwSub, $dietSub, 'cancel', $guard === 'admin' ? 'admin' : 'user');
                } catch (\Throwable $e) {
                    Log::warning('AutoPay cancel skipped during child data deletion.', [
                        'diet_subscription_id' => $dietSub->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $deletionRecord = DB::transaction(function () use ($child, $childId, $parentUserId, $childName, $actor, $reason, $bloodReportPaths): ChildDataDeletionRequest {
            ParentalConsent::query()
                ->where('user_id', $parentUserId)
                ->where('child_id', $childId)
                ->whereNull('withdrawn_at')
                ->update([
                    'withdrawn_at' => now(),
                    'child_id' => null,
                ]);

            $assessmentsCount = $child->assessments()->count();
            $checkInsCount = $child->checkIns()->count();
            $leadsCount = NutritionLead::where('child_id', $childId)->count();
            $detachedSubscriptionsCount = DietSubscription::where('child_id', $childId)->count();

            // Preserve financial billing history without retaining child link or PII
            DietSubscription::where('child_id', $childId)->update([
                'child_id' => null,
                'status' => DB::raw("CASE WHEN status IN ('active', 'paused') THEN 'cancelled' ELSE status END"),
                'cancelled_at' => DB::raw('COALESCE(cancelled_at, CURRENT_TIMESTAMP)'),
            ]);

            NutritionLead::where('child_id', $childId)->delete();
            $child->checkIns()->delete();
            $child->assessments()->each(function ($assessment): void {
                $assessment->delete();
            });
            $child->delete();

            return ChildDataDeletionRequest::create([
                'user_id' => $parentUserId,
                'child_id' => null,
                'child_name_snapshot' => $childName,
                'reason' => $reason,
                'status' => 'completed',
                'requested_at' => now(),
                'processed_at' => now(),
                'processed_by' => $actor->id,
                'summary' => [
                    'assessments_deleted' => $assessmentsCount,
                    'check_ins_deleted' => $checkInsCount,
                    'leads_deleted' => $leadsCount,
                    'subscriptions_detached' => $detachedSubscriptionsCount,
                    'blood_reports_deleted' => count($bloodReportPaths),
                ],
            ]);
        });

        foreach ($bloodReportPaths as $path) {
            try {
                Storage::disk('local')->delete($path);
            } catch (\Throwable) {
            }
        }

        $this->accessLogs->logAccess(
            'deleted_child_data',
            'Child',
            $childId,
            $childId,
            $parentUserId,
            ['deletion_request_id' => $deletionRecord->id, 'reason' => $reason],
            $actor,
            $guard
        );

        app(AuditService::class)->record(
            $deletionRecord,
            'deleted',
            ['child_id' => $childId, 'child_name' => $childName],
            ['status' => 'completed', 'summary' => $deletionRecord->summary]
        );

        return $deletionRecord;
    }
}
