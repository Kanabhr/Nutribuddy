<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\StoreAssessmentRequest;
use App\Models\AssessmentAttempt;
use App\Services\AssessmentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssessmentController extends Controller
{
    public function __construct(private readonly AssessmentService $service) {}

    // ─── Quiz Page ────────────────────────────────────────────────────────────

    /**
     * Show the quiz (always loads all active sections & questions; supports multi-child selection).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $children = $user->children()->orderBy('id')->get();
        $requestedChildId = $request->route('child') ?? $request->query('child_id');

        $selectedChild = $requestedChildId
            ? $user->children()->findOrFail($requestedChildId)
            : $children->first();

        $questionsGrouped = $this->service->getActiveQuestionsGrouped();
        $questions = $this->service->getActiveQuestions();
        $totalQuestions = $questions->count();
        $sectorWeights = AssessmentService::SECTORS;

        return view('frontend.nutrition.assessment.index', compact(
            'questionsGrouped',
            'questions',
            'totalQuestions',
            'sectorWeights',
            'children',
            'selectedChild',
        ));
    }

    // ─── Submit ───────────────────────────────────────────────────────────────

    /**
     * Submit answers, calculate scores, redirect to result.
     */
    public function store(StoreAssessmentRequest $request)
    {
        $validated = $request->validated();
        $childId = $validated['child_id'] ?? null;
        $child = $childId ? $request->user()->children()->findOrFail($childId) : null;

        $attempt = $this->service->calculateAndStore(
            user: $request->user(),
            answers: $validated['answers'],
            child: $child,
        );

        return redirect()
            ->route('user.assessment.result', $attempt)
            ->with('success', 'Assessment completed! Here are your results.');
    }

    // ─── Result Page ──────────────────────────────────────────────────────────

    public function result(Request $request, AssessmentAttempt $attempt): View
    {
        $attempt = $request->user()->assessmentAttempts()->findOrFail($attempt->id);

        $attempt->load(['child', 'sectionScores', 'answers.question', 'answers.option']);

        // Fetch previous attempt for the same child (or unscoped bucket if child_id is null).
        $previousAttempt = AssessmentAttempt::where('user_id', auth()->id())
            ->where('id', '<', $attempt->id)
            ->when(
                $attempt->child_id,
                fn ($q) => $q->where('child_id', $attempt->child_id),
                fn ($q) => $q->whereNull('child_id')
            )
            ->latest()
            ->first();

        return view('frontend.nutrition.assessment.result', compact('attempt', 'previousAttempt'));
    }

    // ─── History ──────────────────────────────────────────────────────────────

    public function history(Request $request): View
    {
        $user = $request->user();
        $children = $user->children()->orderBy('id')->get();
        $selectedChildId = $request->integer('child_id') ?: null;
        $selectedChild = $selectedChildId ? $user->children()->findOrFail($selectedChildId) : null;

        $attempts = AssessmentAttempt::where('user_id', $user->id)
            ->with('child')
            ->when($selectedChildId, fn ($q) => $q->where('child_id', $selectedChildId))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $compareChildId = $selectedChildId;
        $canCompare = false;
        if ($selectedChildId) {
            $canCompare = $attempts->total() >= 2;
        } else {
            $matchingChildId = AssessmentAttempt::where('user_id', $user->id)
                ->whereNotNull('child_id')
                ->select('child_id')
                ->groupBy('child_id')
                ->havingRaw('COUNT(*) >= 2')
                ->orderByRaw('MAX(id) DESC')
                ->value('child_id');

            if ($matchingChildId) {
                $canCompare = true;
                $compareChildId = (int) $matchingChildId;
            } else {
                $canCompare = AssessmentAttempt::where('user_id', $user->id)
                    ->whereNull('child_id')
                    ->count() >= 2;
            }
        }

        return view('frontend.nutrition.assessment.history', compact(
            'attempts',
            'children',
            'selectedChild',
            'selectedChildId',
            'canCompare',
            'compareChildId',
        ));
    }

    // ─── Comparison ───────────────────────────────────────────────────────────

    public function compare(Request $request): View
    {
        $user = $request->user();
        $children = $user->children()->orderBy('id')->get();
        $requestedChildId = $request->integer('child_id') ?: null;

        $selectedChild = null;
        if ($requestedChildId) {
            $selectedChild = $user->children()->findOrFail($requestedChildId);
            $userAttempts = AssessmentAttempt::where('user_id', $user->id)
                ->where('child_id', $selectedChild->id)
                ->with(['sectionScores', 'child'])
                ->latest()
                ->take(2)
                ->get();
        } else {
            $bestChildId = AssessmentAttempt::where('user_id', $user->id)
                ->whereNotNull('child_id')
                ->select('child_id')
                ->groupBy('child_id')
                ->havingRaw('COUNT(*) >= 2')
                ->orderByRaw('MAX(id) DESC')
                ->value('child_id');

            if ($bestChildId) {
                $selectedChild = $children->firstWhere('id', $bestChildId);
                $userAttempts = AssessmentAttempt::where('user_id', $user->id)
                    ->where('child_id', $bestChildId)
                    ->with(['sectionScores', 'child'])
                    ->latest()
                    ->take(2)
                    ->get();
            } else {
                $userAttempts = AssessmentAttempt::where('user_id', $user->id)
                    ->whereNull('child_id')
                    ->with(['sectionScores', 'child'])
                    ->latest()
                    ->take(2)
                    ->get();
            }
        }

        abort_if($userAttempts->count() < 2, 404, 'You need at least 2 attempts for this child to compare.');

        [$latest, $previous] = [$userAttempts->first(), $userAttempts->last()];

        $comparison = $this->service->compareAttempts($latest, $previous);

        return view('frontend.nutrition.assessment.compare', compact(
            'latest',
            'previous',
            'comparison',
            'children',
            'selectedChild',
        ));
    }

    // ─── Detail / Breakdown ───────────────────────────────────────────────────

    public function detail(Request $request, AssessmentAttempt $attempt): View
    {
        $attempt = $request->user()->assessmentAttempts()->findOrFail($attempt->id);

        $attempt->load([
            'child',
            'answers.question.options',
            'answers.option',
            'sectionScores',
        ]);

        // Group answers by section for display.
        $answersBySection = $attempt->answers->groupBy(fn ($a) => $a->question->section);

        return view('frontend.nutrition.assessment.detail', compact('attempt', 'answersBySection'));
    }
}
