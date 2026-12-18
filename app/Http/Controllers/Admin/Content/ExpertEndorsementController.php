<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\ExpertEndorsementRequest;
use App\Http\Requests\Admin\Content\ExpertEndorsementSettingsRequest;
use App\Models\ExpertEndorsement;
use App\Models\Product;
use App\Models\Setting;
use App\Support\ExpertEndorsementConfig;
use App\Support\HtmlSanitizer;
use App\Support\StorefrontCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class ExpertEndorsementController extends Controller
{
    public function index(Request $request): View
    {
        $selectedScope = trim((string) $request->query('scope', ''));
        $search = trim((string) $request->query('search', ''));

        $query = ExpertEndorsement::query()->with('product:id,name');

        if ($selectedScope === 'global') {
            $query->whereNull('product_id');
        } elseif ($selectedScope !== '' && ctype_digit($selectedScope)) {
            $query->where('product_id', (int) $selectedScope);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('credentials', 'like', "%{$search}%")
                    ->orWhere('quote', 'like', "%{$search}%")
                    ->orWhere('video_label', 'like', "%{$search}%");
            });
        }

        $endorsements = $query
            ->orderByRaw('CASE WHEN product_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.content.expert-endorsements.index', [
            'endorsements' => $endorsements,
            'products' => $this->productOptions(),
            'sectionSettings' => ExpertEndorsementConfig::resolveSettings(),
            'colorOptions' => ExpertEndorsementConfig::STAT_COLOR_OPTIONS,
            'selectedScope' => $selectedScope,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('admin.content.expert-endorsements.create', [
            'products' => $this->productOptions(),
        ]);
    }

    public function store(ExpertEndorsementRequest $request): RedirectResponse
    {
        [$data, $uploadedPath] = $this->preparePayload($request);

        try {
            ExpertEndorsement::create($data);
        } catch (Throwable $exception) {
            if ($uploadedPath !== null) {
                Storage::disk('public')->delete($uploadedPath);
            }
            throw $exception;
        }

        StorefrontCache::forgetPdpStatic();

        return redirect()
            ->route('admin.expert-endorsements.index')
            ->with('success', 'Pediatrician endorsement created successfully.');
    }

    public function edit(ExpertEndorsement $expertEndorsement): View
    {
        return view('admin.content.expert-endorsements.edit', [
            'endorsement' => $expertEndorsement,
            'products' => $this->productOptions(),
        ]);
    }

    public function update(ExpertEndorsementRequest $request, ExpertEndorsement $expertEndorsement): RedirectResponse
    {
        $previousStoredVideo = $expertEndorsement->is_uploaded_video ? $expertEndorsement->video_url : null;
        [$data, $uploadedPath] = $this->preparePayload($request, $expertEndorsement);

        try {
            $expertEndorsement->update($data);
        } catch (Throwable $exception) {
            if ($uploadedPath !== null) {
                Storage::disk('public')->delete($uploadedPath);
            }
            throw $exception;
        }

        if ($previousStoredVideo !== null && $data['video_url'] !== $previousStoredVideo) {
            Storage::disk('public')->delete($previousStoredVideo);
        }

        StorefrontCache::forgetPdpStatic();

        return redirect()
            ->route('admin.expert-endorsements.index')
            ->with('success', 'Pediatrician endorsement updated successfully.');
    }

    public function destroy(ExpertEndorsement $expertEndorsement): RedirectResponse
    {
        if ($expertEndorsement->is_uploaded_video && $expertEndorsement->video_url) {
            Storage::disk('public')->delete($expertEndorsement->video_url);
        }

        $expertEndorsement->delete();
        StorefrontCache::forgetPdpStatic();

        return back()->with('success', 'Pediatrician endorsement deleted successfully.');
    }

    public function updateSettings(ExpertEndorsementSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $eyebrow = trim((string) ($validated['eyebrow'] ?? ''));
        $rawTitle = trim((string) ($validated['title'] ?? ''));
        $title = $rawTitle !== '' ? HtmlSanitizer::clean($rawTitle) : '';
        $subtitle = trim((string) ($validated['subtitle'] ?? ''));

        $stats = collect($validated['stats'] ?? [])
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row): array {
                $color = trim((string) ($row['color'] ?? 'var(--pk)'));

                return [
                    'value' => trim((string) ($row['value'] ?? '')),
                    'label' => trim((string) ($row['label'] ?? '')),
                    'color' => array_key_exists($color, ExpertEndorsementConfig::STAT_COLOR_OPTIONS) ? $color : 'var(--pk)',
                ];
            })
            ->filter(fn (array $row) => $row['value'] !== '' || $row['label'] !== '')
            ->values()
            ->all();

        DB::transaction(function () use ($eyebrow, $title, $subtitle, $stats): void {
            Setting::set(ExpertEndorsementConfig::SETTING_EYEBROW, $eyebrow, ExpertEndorsementConfig::SETTING_GROUP);
            Setting::set(ExpertEndorsementConfig::SETTING_TITLE, $title, ExpertEndorsementConfig::SETTING_GROUP);
            Setting::set(ExpertEndorsementConfig::SETTING_SUBTITLE, $subtitle, ExpertEndorsementConfig::SETTING_GROUP);
            Setting::set(ExpertEndorsementConfig::SETTING_STATS, json_encode($stats), ExpertEndorsementConfig::SETTING_GROUP);
        });

        StorefrontCache::forgetPdpStatic();

        return redirect()
            ->route('admin.expert-endorsements.index')
            ->with('success', 'Pediatricians Say section settings updated successfully.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function preparePayload(ExpertEndorsementRequest $request, ?ExpertEndorsement $existing = null): array
    {
        $data = $request->validated();
        $data['product_id'] = ! empty($data['product_id']) ? (int) $data['product_id'] : null;
        $data['name'] = trim((string) $data['name']);
        $data['credentials'] = filled($data['credentials'] ?? null) ? trim((string) $data['credentials']) : null;
        $data['quote'] = trim((string) $data['quote']);
        $data['video_label'] = filled($data['video_label'] ?? null) ? trim((string) $data['video_label']) : null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        $urlInput = filled($data['video_url'] ?? null) ? trim((string) $data['video_url']) : null;
        unset($data['video_file'], $data['remove_current_video']);

        $uploadedPath = null;
        if ($request->hasFile('video_file')) {
            $uploadedPath = $request->file('video_file')->store(ExpertEndorsementConfig::STORAGE_DIR, 'public');
            $data['video_url'] = $uploadedPath;
        } elseif ($urlInput !== null) {
            $data['video_url'] = $urlInput;
        } elseif ($existing && $existing->is_uploaded_video && ! $request->boolean('remove_current_video')) {
            $data['video_url'] = $existing->video_url;
        } else {
            $data['video_url'] = null;
        }

        return [$data, $uploadedPath];
    }

    private function productOptions()
    {
        return Product::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
