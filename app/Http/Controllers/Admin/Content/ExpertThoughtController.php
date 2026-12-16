<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\ExpertThoughtRequest;
use App\Models\ExpertThought;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ExpertThoughtController extends Controller
{
    /**
     * Display the paginated list of expert thoughts.
     */
    public function index(): View
    {
        return view('admin.content.expert-thoughts.index', [
            'thoughts' => ExpertThought::orderBy('sort_order')->orderByDesc('id')->paginate(15),
        ]);
    }

    /**
     * Show the form for creating a new expert thought.
     */
    public function create(): View
    {
        return view('admin.content.expert-thoughts.create', [
            'iconOptions' => ExpertThought::ICON_LABELS,
        ]);
    }

    /**
     * Persist a newly created expert thought.
     */
    public function store(ExpertThoughtRequest $request): RedirectResponse
    {
        $data = $this->preparePayload($request);
        ExpertThought::create($data);

        return redirect()->route('admin.expert-thoughts.index')
            ->with('success', 'Expert thought created successfully.');
    }

    /**
     * Show the form for editing an existing expert thought.
     */
    public function edit(ExpertThought $expertThought): View
    {
        return view('admin.content.expert-thoughts.edit', [
            'thought' => $expertThought,
            'iconOptions' => ExpertThought::ICON_LABELS,
        ]);
    }

    /**
     * Update an existing expert thought.
     */
    public function update(ExpertThoughtRequest $request, ExpertThought $expertThought): RedirectResponse
    {
        $data = $this->preparePayload($request, $expertThought);
        $expertThought->update($data);

        return redirect()->route('admin.expert-thoughts.index')
            ->with('success', 'Expert thought updated successfully.');
    }

    /**
     * Remove an expert thought and its uploaded avatar if present.
     */
    public function destroy(ExpertThought $expertThought): RedirectResponse
    {
        $this->deleteImage($expertThought);
        $expertThought->delete();

        return back()->with('success', 'Expert thought deleted successfully.');
    }

    /**
     * Normalize validated inputs and handle avatar upload or removal.
     */
    private function preparePayload(ExpertThoughtRequest $request, ?ExpertThought $thought = null): array
    {
        $data = $request->validated();
        $data['status'] = $request->boolean('status');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['quote'] = trim((string) $data['quote']);
        unset($data['image'], $data['remove_current_image']);

        if ($request->hasFile('image')) {
            if ($thought) {
                $this->deleteImage($thought);
            }
            $data['image_path'] = $request->file('image')->store('expert-thoughts', 'public');
        } elseif ($thought && $request->boolean('remove_current_image')) {
            $this->deleteImage($thought);
            $data['image_path'] = null;
        }

        return $data;
    }

    private function deleteImage(ExpertThought $thought): void
    {
        if ($thought->image_path) {
            Storage::disk('public')->delete($thought->image_path);
        }
    }
}
