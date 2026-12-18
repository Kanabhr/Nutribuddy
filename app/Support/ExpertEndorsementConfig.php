<?php

namespace App\Support;

use App\Models\PodcastEpisode;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ExpertEndorsementConfig
{
    public const SETTING_GROUP = 'expert_endorsements';

    public const SETTING_EYEBROW = 'expert_endorsement_eyebrow';

    public const SETTING_TITLE = 'expert_endorsement_title';

    public const SETTING_SUBTITLE = 'expert_endorsement_subtitle';

    public const SETTING_STATS = 'expert_endorsement_stats';

    public const STORAGE_DIR = 'expert-endorsements/videos';

    /** @var array<string, string> */
    public const STAT_COLOR_OPTIONS = [
        'var(--pk)' => 'Pink',
        'var(--ye)' => 'Yellow',
        'var(--mn)' => 'Mint Green',
        'var(--sk)' => 'Sky Blue',
    ];

    /**
     * @return array<int, array{value: string, label: string, color: string}>
     */
    public static function defaultStats(): array
    {
        return [
            ['value' => '50+', 'label' => 'Pediatricians', 'color' => 'var(--pk)'],
            ['value' => '3 Yrs', 'label' => 'R&D Per Product', 'color' => 'var(--ye)'],
            ['value' => '10K+', 'label' => 'Happy Families', 'color' => 'var(--mn)'],
        ];
    }

    /**
     * Resolve storefront and admin settings for the Pediatricians Say section.
     *
     * @return array{
     *     eyebrow: string,
     *     title: string,
     *     subtitle: string,
     *     raw_eyebrow: string,
     *     raw_title: string,
     *     raw_subtitle: string,
     *     stats: array<int, array{value: string, label: string, color: string}>,
     *     stats_form_rows: array<int, array{value: string, label: string, color: string}>
     * }
     */
    public static function resolveSettings(): array
    {
        $rawEyebrow = trim((string) Setting::get(self::SETTING_EYEBROW, ''));
        $rawTitle = trim((string) Setting::get(self::SETTING_TITLE, ''));
        $rawSubtitle = trim((string) Setting::get(self::SETTING_SUBTITLE, ''));

        $defaultEyebrow = __('product.endorsements.eyebrow');
        $defaultTitle = __('product.endorsements.title');
        $defaultSubtitle = __('product.endorsements.subtitle', ['brand' => config('app.name')]);

        $stats = collect(Setting::getJson(self::SETTING_STATS, []))
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row): array {
                $color = trim((string) ($row['color'] ?? ''));

                return [
                    'value' => trim((string) ($row['value'] ?? '')),
                    'label' => trim((string) ($row['label'] ?? '')),
                    'color' => array_key_exists($color, self::STAT_COLOR_OPTIONS) ? $color : 'var(--pk)',
                ];
            })
            ->filter(fn (array $row) => $row['value'] !== '' || $row['label'] !== '')
            ->values()
            ->all();

        $defaultStats = self::defaultStats();
        $statsFormRows = [];
        for ($i = 0; $i < 3; $i++) {
            $statsFormRows[] = $stats[$i] ?? [
                'value' => '',
                'label' => '',
                'color' => $defaultStats[$i]['color'] ?? 'var(--pk)',
            ];
        }

        return [
            'eyebrow' => $rawEyebrow !== '' ? $rawEyebrow : $defaultEyebrow,
            'title' => HtmlSanitizer::clean($rawTitle !== '' ? $rawTitle : $defaultTitle),
            'subtitle' => $rawSubtitle !== '' ? $rawSubtitle : $defaultSubtitle,
            'raw_eyebrow' => $rawEyebrow,
            'raw_title' => $rawTitle,
            'raw_subtitle' => $rawSubtitle,
            'stats' => $stats,
            'stats_form_rows' => $statsFormRows,
        ];
    }

    public static function isStoredVideoPath(?string $videoUrl): bool
    {
        $path = trim((string) $videoUrl);

        return $path !== ''
            && Str::startsWith($path, self::STORAGE_DIR.'/')
            && Storage::disk('public')->exists($path);
    }

    /**
     * Normalize a configured endorsement video URL or stored video file into playable media info.
     *
     * @return array{type: 'youtube'|'video'|'external', embed_url?: string, src?: string, url?: string}|null
     */
    public static function resolveVideoMedia(?string $videoUrl): ?array
    {
        $url = trim((string) $videoUrl);
        if ($url === '') {
            return null;
        }

        $youtubeId = PodcastEpisode::extractYoutubeId($url);
        if ($youtubeId !== null) {
            return [
                'type' => 'youtube',
                'embed_url' => 'https://www.youtube-nocookie.com/embed/'.$youtubeId.'?autoplay=1&rel=0',
            ];
        }

        if (self::isStoredVideoPath($url)) {
            return [
                'type' => 'video',
                'src' => route('storage.public', ['path' => $url]),
            ];
        }

        if (filter_var($url, FILTER_VALIDATE_URL)) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (! in_array($scheme, ['http', 'https'], true)) {
                return null;
            }

            $path = strtolower((string) parse_url($url, PHP_URL_PATH));
            if (Str::endsWith($path, ['.mp4', '.webm', '.ogg', '.m4v'])) {
                return [
                    'type' => 'video',
                    'src' => $url,
                ];
            }

            return [
                'type' => 'external',
                'url' => $url,
            ];
        }

        return null;
    }
}
