<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Services\MediaStorage;

class Brand
{
    /** URL of the full logo when the branding setting is "logo only", otherwise null (callers fall back to icon + text). */
    public static function fullLogoUrl(): ?string
    {
        $logo = AppSetting::getValue('app_logo', null);
        if (! $logo || AppSetting::getValue('header_branding_type', 'text') !== 'logo') {
            return null;
        }

        return str_starts_with($logo, 'branding/')
            ? route('media.branding', ['file' => basename($logo)])
            : MediaStorage::url($logo);
    }
}
