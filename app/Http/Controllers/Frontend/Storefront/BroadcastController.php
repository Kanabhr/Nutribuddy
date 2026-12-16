<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\StorePodcastGuestRequest;
use App\Http\Requests\Frontend\StorePodcastQuestionRequest;
use App\Models\ExpertThought;
use App\Models\PodcastEpisode;
use App\Models\PodcastLead;
use App\Models\PodcastShort;
use App\Models\PodcastShortCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BroadcastController extends Controller
{
    public function index(): View
    {
        $podcastEpisodes = PodcastEpisode::active()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        $shortCategories = PodcastShortCategory::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $podcastShorts = PodcastShort::active()
            ->with(['categories' => fn ($q) => $q->active()->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        $expertThoughts = ExpertThought::active()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        return view('frontend.storefront.pages.broadcast', [
            'latestPodcastEpisode' => $podcastEpisodes->first(),
            'podcastEpisodes' => $podcastEpisodes,
            'shortCategories' => $shortCategories,
            'podcastShorts' => $podcastShorts,
            'expertThoughts' => $expertThoughts,
        ]);
    }

    public function storeQuestion(StorePodcastQuestionRequest $request): JsonResponse|RedirectResponse
    {
        $data = $request->validated();
        $name = isset($data['parent_name']) && trim((string) $data['parent_name']) !== ''
            ? trim((string) $data['parent_name'])
            : null;
        $childAge = isset($data['child_age']) && trim((string) $data['child_age']) !== ''
            ? trim((string) $data['child_age'])
            : null;

        $lead = PodcastLead::create([
            'lead_type' => PodcastLead::TYPE_QUESTION,
            'name' => $name,
            'child_age' => $childAge,
            'message' => trim((string) $data['question']),
            'status' => 'new',
        ]);

        $message = 'Thank you! Your question has been saved for our next podcast episode.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'lead_id' => $lead->id,
            ], 201);
        }

        return back()->with('podcast_question_success', $message);
    }

    public function storeGuest(StorePodcastGuestRequest $request): JsonResponse|RedirectResponse
    {
        $data = $request->validated();

        $lead = PodcastLead::create([
            'lead_type' => PodcastLead::TYPE_GUEST,
            'name' => trim((string) $data['guest_name']),
            'expertise' => trim((string) $data['expertise']),
            'email' => trim((string) $data['email']),
            'phone' => trim((string) $data['phone']),
            'message' => trim((string) $data['topic']),
            'status' => 'new',
        ]);

        $message = 'Thank you! Your guest application has been received. Our team will reach out soon.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'lead_id' => $lead->id,
            ], 201);
        }

        return back()->with('podcast_guest_success', $message);
    }
}
