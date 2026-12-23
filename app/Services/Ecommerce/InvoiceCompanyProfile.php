<?php

namespace App\Services\Ecommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class InvoiceCompanyProfile
{
    /** About three times the largest size the logo is printed at, so it stays sharp. */
    private const PDF_LOGO_MAX_WIDTH = 660;

    private const PDF_LOGO_MAX_HEIGHT = 330;

    /**
     * Resolve seller/company identity, contact info, GST/PAN/CIN, and logo paths for all invoices.
     *
     * @return array<string, string|null>
     */
    public static function resolve(): array
    {
        $companyName = (string) (Setting::get('company_name') ?: Setting::get('site_name', 'NutriBuddy'));

        $companyAddress = (string) (
            Setting::get('side_section_address')
            ?: (Setting::get('company_address')
            ?: (Setting::get('address') ?: '313, Pehel Lakeview, Beside Tragad Underpass, Near Vaishno Devi Circle, Ahmedabad, Gujarat - 382501'))
        );

        $companyPhone = (string) (
            Setting::get('side_section_contact_number')
            ?: (Setting::get('company_phone')
            ?: (Setting::get('contact_phone') ?: '85362536523'))
        );

        $companyEmail = (string) (
            Setting::get('side_section_email')
            ?: (Setting::get('company_email')
            ?: (Setting::get('contact_email') ?: 'hello@nutribuddy.in'))
        );

        $rawWebsite = (string) Setting::get('website_url', '');
        if ($rawWebsite !== '' && ! str_contains($rawWebsite, '127.0.0.1') && ! str_contains($rawWebsite, 'localhost')) {
            $companyWebsite = preg_replace('#^https?://#', '', rtrim($rawWebsite, '/')) ?: 'www.nutribuddy.in';
        } else {
            $companyWebsite = 'www.nutribuddy.in';
        }

        $companyGst = strtoupper(trim((string) Setting::get('gst_number', '')));
        // A GSTIN contains its holder's PAN, so invoices can never show two different PANs.
        $companyPan = self::panFromGstin($companyGst) ?? strtoupper(trim((string) Setting::get('pan_number', '')));
        $companyCin = strtoupper(trim((string) Setting::get('cin_number', '')));

        $sellerState = (string) (Setting::get('store_state')
            ?: (str_contains($companyAddress, 'Karnataka') ? 'Karnataka' : 'Gujarat'));

        return [
            'companyName' => $companyName,
            'companyAddress' => $companyAddress,
            'companyPhone' => $companyPhone,
            'companyEmail' => $companyEmail,
            'companyWebsite' => $companyWebsite,
            'companyGst' => $companyGst,
            'companyPan' => $companyPan,
            'companyCin' => $companyCin,
            'sellerState' => $sellerState,
            'logoUrl' => self::logoUrl(),
            'logoBase64' => self::logoBase64(),
        ];
    }

    public const GSTIN_PATTERN = '/^\d{2}([A-Z]{5}\d{4}[A-Z])[1-9A-Z]Z[0-9A-Z]$/';

    public const PAN_PATTERN = '/^[A-Z]{5}\d{4}[A-Z]$/';

    public static function panFromGstin(?string $gstin): ?string
    {
        return preg_match(self::GSTIN_PATTERN, strtoupper(trim((string) $gstin)), $match) ? $match[1] : null;
    }

    public static function logoUrl(): string
    {
        $customLogo = Setting::get('side_section_logo') ?: Setting::get('site_logo');

        if ($customLogo && Storage::disk('public')->exists($customLogo)) {
            return asset('storage/'.$customLogo);
        }
        if ($customLogo && file_exists(public_path('storage/'.$customLogo))) {
            return asset('storage/'.$customLogo);
        }
        if ($customLogo && file_exists(public_path('assets/images/auth/'.basename($customLogo)))) {
            return asset('assets/images/auth/'.basename($customLogo));
        }
        if (file_exists(public_path('img/logo.png'))) {
            return asset('img/logo.png');
        }

        return asset('assets/images/logo.png');
    }

    public static function logoBase64(): ?string
    {
        $customLogo = Setting::get('side_section_logo') ?: Setting::get('site_logo');
        $candidates = [];

        if ($customLogo && Storage::disk('public')->exists($customLogo)) {
            $candidates[] = Storage::disk('public')->path($customLogo);
        }
        if ($customLogo) {
            $candidates[] = public_path('storage/'.$customLogo);
            $candidates[] = public_path('assets/images/auth/'.basename($customLogo));
        }
        $candidates[] = public_path('img/logo.png');
        $candidates[] = public_path('assets/images/logo.png');

        foreach ($candidates as $fullPath) {
            if ($fullPath && file_exists($fullPath)) {
                return self::pdfLogoUri($fullPath);
            }
        }

        return null;
    }

    /**
     * DomPDF redraws a transparent PNG pixel by pixel, so a full-size logo can use up PHP's memory limit.
     * Embed a copy sized for print instead. The copy is cached until the logo file changes.
     */
    private static function pdfLogoUri(string $path): string
    {
        $key = 'invoice-logo:'.md5($path.'|'.filemtime($path).'|'.filesize($path));

        return Cache::remember($key, now()->addMonth(), function () use ($path): string {
            $mime = mime_content_type($path) ?: 'image/png';
            $data = (string) file_get_contents($path);
            $size = @getimagesizefromstring($data);
            $scale = $size ? min(1, self::PDF_LOGO_MAX_WIDTH / $size[0], self::PDF_LOGO_MAX_HEIGHT / $size[1]) : 1;

            if ($scale < 1 && function_exists('imagecreatefromstring') && ($source = @imagecreatefromstring($data))) {
                $width = max(1, (int) round($size[0] * $scale));
                $height = max(1, (int) round($size[1] * $scale));
                $copy = imagecreatetruecolor($width, $height);
                imagealphablending($copy, false);
                imagesavealpha($copy, true);
                imagecopyresampled($copy, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
                ob_start();
                imagepng($copy);
                $data = (string) ob_get_clean();
                $mime = 'image/png';
            }

            return 'data:'.$mime.';base64,'.base64_encode($data);
        });
    }

    /**
     * Return a base64 SVG data URI for DomPDF contact icons (phone, email, web).
     */
    public static function pdfIconUri(string $name): string
    {
        $paths = match ($name) {
            'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/>',
            'email' => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
            default => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        };

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'.$paths.'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
