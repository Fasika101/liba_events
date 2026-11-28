<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\AppBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class BrandingSettingsController extends Controller
{
    public function edit()
    {
        return view('super-admin.branding.edit', [
            'logoUrl' => AppBranding::logoUrl(),
            'logoPath' => AppBranding::logoRelativePath(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            // Avoid Laravel's "image" rule so SVG uploads are allowed.
            'logo' => ['required', 'file', 'mimes:jpeg,jpg,png,gif,webp,svg', 'max:2048'],
        ], [
            'logo.required' => 'Choose a logo image to upload.',
            'logo.mimes' => 'Use PNG, JPG, WebP, GIF, or SVG.',
            'logo.max' => 'Logo must be 2 MB or smaller.',
        ]);

        $dir = public_path('images/branding');
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        // Remove previous uploaded branding files (keep default images/logo.* untouched).
        foreach (File::files($dir) as $file) {
            if (str_starts_with($file->getFilename(), 'logo.')) {
                File::delete($file->getPathname());
            }
        }

        $ext = strtolower($data['logo']->getClientOriginalExtension() ?: 'png');
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $filename = 'logo.'.$ext;
        $data['logo']->move($dir, $filename);

        $relative = 'images/branding/'.$filename;
        Setting::set(AppBranding::LOGO_SETTING_KEY, $relative);

        return redirect()
            ->route('super-admin.branding.edit')
            ->with('status', 'App logo updated. It now appears on sign-in, sidebar, and Mini App.');
    }

    public function destroy()
    {
        $stored = Setting::get(AppBranding::LOGO_SETTING_KEY);
        if (filled($stored)) {
            $full = public_path(ltrim((string) $stored, '/'));
            if (is_file($full) && str_contains((string) $stored, 'images/branding/')) {
                File::delete($full);
            }
        }

        Setting::set(AppBranding::LOGO_SETTING_KEY, null);

        return redirect()
            ->route('super-admin.branding.edit')
            ->with('status', 'Custom logo removed. Default logo (if any) will be used.');
    }
}
