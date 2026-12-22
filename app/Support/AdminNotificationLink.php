<?php

namespace App\Support;

/**
 * Admin notification links are stored as site-relative paths so they keep working
 * when APP_URL differs between the queue worker and the browser (or later changes).
 * Notifications saved before that change hold a full URL, possibly pointing at
 * http://localhost; relative() reduces those to a path as well when they are shown.
 */
class AdminNotificationLink
{
    public static function relative(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        // Only plain http(s) or already-relative links are ever rendered as a link.
        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        return $path
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }
}
