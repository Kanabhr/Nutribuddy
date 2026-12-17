<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Resolves cached storefront brand, header/footer contact, social, and default SEO settings from single-source keys.
 */
final class StorefrontSettings
{
    public const INSTANCE_KEY = 'storefront.brand_settings';

    public const DEFAULT_PHONE = '1800-123-4567';

    public const DEFAULT_EMAIL = 'hello@nutribuddy.in';

    public const DEFAULT_ADDRESS = 'Office No. - 313, Pehel Lakeview, Beside Tragad Underpass, Near Vaishno Devi Circle, Ahmedabad, Gujarat - 382501';

    /** @var array<string, string> */
    public const SOCIAL_PLATFORMS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'twitter' => 'Twitter / X',
        'linkedin' => 'LinkedIn',
        'youtube' => 'YouTube',
        'tiktok' => 'TikTok',
        'pinterest' => 'Pinterest',
        'website' => 'Website',
    ];

    /**
     * Resolve all storefront brand and header/footer fields once per request.
     *
     * @return array<string, mixed>
     */
    public static function resolve(): array
    {
        $container = app();
        if ($container->bound(self::INSTANCE_KEY)) {
            $bound = $container->make(self::INSTANCE_KEY);
            if (is_array($bound)) {
                return $bound;
            }
        }

        $siteName = trim((string) Setting::get('site_name', 'NutriBuddy')) ?: 'NutriBuddy';
        $phone = trim((string) (Setting::get('side_section_contact_number') ?: Setting::get('contact_phone', ''))) ?: self::DEFAULT_PHONE;
        $email = trim((string) (Setting::get('side_section_email') ?: Setting::get('contact_email', ''))) ?: self::DEFAULT_EMAIL;
        $address = trim((string) (Setting::get('side_section_address') ?: Setting::get('address', ''))) ?: self::DEFAULT_ADDRESS;
        $description = trim((string) Setting::get('side_section_description', ''));
        $websiteUrl = trim((string) Setting::get('website_url', config('app.url', 'https://nutribuddy.in')));
        $metaDescription = trim((string) Setting::get('meta_description', 'Your Health Partner - Premium Nutrition & Wellness Store'));
        $metaKeywords = trim((string) Setting::get('meta_keywords', 'nutrition, wellness, health, supplements'));

        $resolved = [
            'siteName' => $siteName,
            'websiteUrl' => $websiteUrl,
            'metaDescription' => $metaDescription,
            'metaKeywords' => $metaKeywords,
            'logoUrl' => self::resolveLogoUrl(),
            'phone' => $phone,
            'telHref' => preg_replace('/[^0-9+]/', '', $phone) ?: '18001234567',
            'email' => $email,
            'address' => $address,
            'description' => $description,
            'socialLinks' => self::resolveSocialLinks(),
        ];

        $container->instance(self::INSTANCE_KEY, $resolved);

        return $resolved;
    }

    public static function resolveLogoUrl(): string
    {
        $path = trim((string) Setting::get('side_section_logo', ''));

        if ($path !== '') {
            try {
                if (Storage::disk('public')->exists($path)) {
                    $version = Storage::disk('public')->lastModified($path);

                    return asset('storage/'.$path).($version ? '?v='.$version : '');
                }
            } catch (\Throwable) {
            }
        }

        return asset('img/logo.png');
    }

    /**
     * @return list<array{platform: string, label: string, url: string, icon: ?string, monogram: string}>
     */
    public static function resolveSocialLinks(): array
    {
        $rawLinks = Setting::getJson('side_section_social_links', []);
        $iconAssets = [
            'instagram' => 'img/instagram.png',
            'facebook' => 'img/facebook.png',
            'twitter' => 'img/twitter.png',
            'linkedin' => 'img/linkedin.png',
            'whatsapp' => 'img/whatsapp.png',
        ];
        $monograms = [
            'facebook' => 'f',
            'instagram' => 'IG',
            'twitter' => 'X',
            'linkedin' => 'in',
            'youtube' => 'YT',
            'tiktok' => 'TT',
            'pinterest' => 'P',
            'website' => 'Web',
        ];

        $resolved = [];
        foreach ($rawLinks as $item) {
            if (! is_array($item)) {
                continue;
            }
            $platform = strtolower(trim((string) ($item['platform'] ?? '')));
            $url = trim((string) ($item['url'] ?? ''));
            if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (! in_array($scheme, ['http', 'https'], true)) {
                continue;
            }

            $iconRel = $iconAssets[$platform] ?? null;
            $iconUrl = ($iconRel && file_exists(public_path($iconRel))) ? asset($iconRel) : null;

            $resolved[] = [
                'platform' => $platform ?: 'website',
                'label' => self::SOCIAL_PLATFORMS[$platform] ?? ucfirst($platform ?: 'Website'),
                'url' => $url,
                'icon' => $iconUrl,
                'monogram' => $monograms[$platform] ?? strtoupper(substr($platform ?: 'W', 0, 2)),
            ];
        }

        return $resolved;
    }
}
