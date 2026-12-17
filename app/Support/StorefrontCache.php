<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Centralizes cache keys and invalidation helpers for storefront and settings data.
 */
final class StorefrontCache
{
    public const SETTING_ALL = 'app.settings.all_v1';

    public const SETTING_INSTANCE = 'settings.all_map';

    public const HOME_PAGE_DATA = 'storefront.home_page_data.v1';

    public const PDP_VERSION = 'storefront.pdp_version_v1';

    public const NOTIFICATION_TEMPLATES = 'notification_templates.all_v1';

    public const WHATSAPP_LIFECYCLE_CAMPAIGNS = 'whatsapp_lifecycle_campaigns.all_v1';

    /** @var array<int, string> */
    public const CATALOG_META_KEYS = [
        'storefront.product_catalog_meta.v1',
        'storefront.product_catalog_meta.v2',
        'storefront.product_catalog_meta.v3',
    ];

    public static function resetLocalSettingsMemory(): void
    {
        if (class_exists(\App\Models\Setting::class)) {
            try {
                $ref = new \ReflectionProperty(\App\Models\Setting::class, 'cachedValues');
                $ref->setAccessible(true);
                $ref->setValue(null, []);
            } catch (\Throwable) {
            }
        }

        if (app()->bound(self::SETTING_INSTANCE)) {
            app()->forgetInstance(self::SETTING_INSTANCE);
        }

        if (app()->bound(StorefrontSettings::INSTANCE_KEY)) {
            app()->forgetInstance(StorefrontSettings::INSTANCE_KEY);
        }
    }

    public static function forgetSettings(): void
    {
        self::resetLocalSettingsMemory();

        try {
            Cache::forget(self::SETTING_ALL);
        } catch (\Throwable) {
        }
    }

    public static function pdpVersion(): string
    {
        try {
            return (string) Cache::rememberForever(
                self::PDP_VERSION,
                fn (): string => (string) now()->timestamp.'.'.substr(md5((string) microtime(true)), 0, 6)
            );
        } catch (\Throwable) {
            return '1';
        }
    }

    public static function forgetPdpStatic(): void
    {
        try {
            Cache::forever(self::PDP_VERSION, (string) now()->timestamp.'.'.substr(md5((string) microtime(true)), 0, 6));
        } catch (\Throwable) {
        }
    }

    public static function forgetCatalogMeta(): void
    {
        try {
            foreach (self::CATALOG_META_KEYS as $key) {
                Cache::forget($key);
            }
        } catch (\Throwable) {
        }
    }

    public static function forgetHomePageData(): void
    {
        try {
            Cache::forget(self::HOME_PAGE_DATA);
        } catch (\Throwable) {
        }
    }

    public static function forgetCatalogAndHome(): void
    {
        self::forgetCatalogMeta();
        self::forgetHomePageData();
        self::forgetPdpStatic();
    }

    public static function forgetNotificationTemplates(): void
    {
        try {
            Cache::forget(self::NOTIFICATION_TEMPLATES);
            Cache::forget(self::WHATSAPP_LIFECYCLE_CAMPAIGNS);
        } catch (\Throwable) {
        }
    }

    public static function adminNavbarNotificationsKey(int $adminId): string
    {
        return 'admin.navbar_notif.v1.'.$adminId;
    }

    public static function forgetAdminNavbarNotifications(?int $adminId = null): void
    {
        if (! $adminId) {
            return;
        }

        try {
            Cache::forget(self::adminNavbarNotificationsKey($adminId));
        } catch (\Throwable) {
        }
    }
}
