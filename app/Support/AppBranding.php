<?php

namespace App\Support;

use App\Models\Setting;

class AppBranding
{
    public const LOGO_SETTING_KEY = 'app.logo_path';

    /**
     * Public URL for the platform logo, or null when none is available.
     */
    public static function logoUrl(): ?string
    {
        $path = self::logoRelativePath();

        return $path ? asset($path).'?v='.self::logoVersion($path) : null;
    }

    /**
     * Relative path under /public, e.g. images/branding/logo.png
     */
    public static function logoRelativePath(): ?string
    {
        $stored = Setting::get(self::LOGO_SETTING_KEY);
        if (filled($stored)) {
            $relative = ltrim((string) $stored, '/');
            if (is_file(public_path($relative))) {
                return $relative;
            }
        }

        foreach (['images/logo.svg', 'images/logo.png', 'images/logo.jpg', 'images/logo.jpeg', 'images/logo.webp'] as $fallback) {
            if (is_file(public_path($fallback))) {
                return $fallback;
            }
        }

        return null;
    }

    public static function hasLogo(): bool
    {
        return self::logoRelativePath() !== null;
    }

    private static function logoVersion(string $relative): string
    {
        $full = public_path($relative);
        $mtime = is_file($full) ? (string) filemtime($full) : '0';

        return substr(md5($relative.'|'.$mtime), 0, 8);
    }
}
