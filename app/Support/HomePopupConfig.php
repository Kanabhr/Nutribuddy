<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

final class HomePopupConfig
{
    public const SETTING_ENABLED = 'home_popup_enabled';

    public const SETTING_IMAGE_PATH = 'home_popup_image_path';

    public const SETTING_GROUP = 'home_popup';

    public const STORAGE_DIR = 'home-popup';

    /**
     * Resolve the current dynamic home page popup state from stored settings.
     *
     * @return array{enabled: bool, image_path: ?string, image_url: ?string, should_display: bool}
     */
    public static function resolve(): array
    {
        $enabled = filter_var(Setting::get(self::SETTING_ENABLED, '0'), FILTER_VALIDATE_BOOLEAN);
        $imagePath = trim((string) Setting::get(self::SETTING_IMAGE_PATH, ''));

        $imageExists = $imagePath !== '' && Storage::disk('public')->exists($imagePath);
        $imageUrl = $imageExists
            ? route('storage.public', ['path' => $imagePath])
            : null;

        return [
            'enabled' => $enabled,
            'image_path' => $imagePath !== '' ? $imagePath : null,
            'image_url' => $imageUrl,
            'should_display' => $enabled && $imageUrl !== null,
        ];
    }
}
