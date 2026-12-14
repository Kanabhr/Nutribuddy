<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\UpdateHomePopupRequest;
use App\Models\Setting;
use App\Support\HomePopupConfig;
use App\Support\StorefrontCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class HomePopupController extends Controller
{
    /**
     * Show the dynamic Home Popup configuration form.
     */
    public function edit(): View
    {
        return view('admin.content.home-popup.edit', [
            'popup' => HomePopupConfig::resolve(),
        ]);
    }

    /**
     * Update the Home Popup enabled flag and uploaded image.
     */
    public function update(UpdateHomePopupRequest $request): RedirectResponse
    {
        $enabled = $request->boolean('status') ? '1' : '0';
        $previousPath = trim((string) Setting::get(HomePopupConfig::SETTING_IMAGE_PATH, ''));
        $uploadedPath = $request->hasFile('image')
            ? $request->file('image')->store(HomePopupConfig::STORAGE_DIR, 'public')
            : null;
        $removeImage = $uploadedPath === null && $request->boolean('remove_current_image');

        try {
            DB::transaction(function () use ($enabled, $uploadedPath, $removeImage, $previousPath): void {
                Setting::set(HomePopupConfig::SETTING_ENABLED, $enabled, HomePopupConfig::SETTING_GROUP);

                if ($uploadedPath !== null) {
                    Setting::set(HomePopupConfig::SETTING_IMAGE_PATH, $uploadedPath, HomePopupConfig::SETTING_GROUP);
                } elseif ($removeImage) {
                    Setting::set(HomePopupConfig::SETTING_IMAGE_PATH, '', HomePopupConfig::SETTING_GROUP);
                } elseif ($previousPath === '' && Setting::where('key', HomePopupConfig::SETTING_IMAGE_PATH)->doesntExist()) {
                    Setting::set(HomePopupConfig::SETTING_IMAGE_PATH, '', HomePopupConfig::SETTING_GROUP);
                }
            });
        } catch (Throwable $exception) {
            if ($uploadedPath !== null) {
                Storage::disk('public')->delete($uploadedPath);
            }
            throw $exception;
        }

        if (($uploadedPath !== null || $removeImage) && $previousPath !== '' && $previousPath !== $uploadedPath) {
            Storage::disk('public')->delete($previousPath);
        }

        StorefrontCache::forgetHomePageData();

        return redirect()
            ->route('admin.home-popup.edit')
            ->with('success', 'Home popup settings updated successfully.');
    }
}
