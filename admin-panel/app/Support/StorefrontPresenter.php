<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Services\MediaStorage;

class StorefrontPresenter
{
    public static function mediaUrl(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') return null;
        $path = trim($path);
        if (str_starts_with($path, '/storage/')) {
            $path = substr($path, 9);
        } elseif (str_starts_with($path, 'storage/')) {
            $path = substr($path, 8);
        }
        if (str_starts_with($path, '/')) return $path;
        return MediaStorage::url($path);
    }

    public static function storeLogo(object|array|null $store): ?string
    {
        return self::mediaUrl(data_get($store, 'logo') ?? data_get($store, 'logo_image') ?? data_get($store, 'meta.logo'));
    }

    public static function storeCover(object|array|null $store): ?string
    {
        return self::mediaUrl(data_get($store, 'cover_image') ?? data_get($store, 'banner_image') ?? data_get($store, 'meta.cover_image'));
    }

    public static function productImage(object|array|null $product): ?string
    {
        return self::productImages($product)[0] ?? null;
    }

    public static function productImages(object|array|null $product): array
    {
        // If $product is null or not an object/array, return empty array
        if (empty($product) || !(is_object($product) || is_array($product))) {
            return [];
        }

        // Get image from various possible locations
        $image = data_get($product, 'image');
        $featuredImage = data_get($product, 'featured_image');
        $images = data_get($product, 'images', []);
        
        // If images is a string, convert to array
        if (is_string($images)) {
            $images = [$images];
        }
        
        // If images is an object, convert to array
        if (is_object($images)) {
            $images = (array) $images;
        }

        // Collect all possible image sources
        $allImages = collect([$image, $featuredImage])
            ->merge((array) $images)
            ->map(function ($img) {
                if (is_array($img) || is_object($img)) {
                    $img = data_get($img, 'url') ?? data_get($img, 'path') ?? data_get($img, 'image');
                }
                return self::mediaUrl(is_string($img) ? $img : null);
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $allImages;
    }

    public static function categoryImage(object|array|string|null $category): ?string
    {
        if (! is_object($category) && ! is_array($category)) {
            return null;
        }

        return self::mediaUrl(data_get($category, 'image') ?? data_get($category, 'icon_image') ?? data_get($category, 'icon'));
    }

    public static function categoryCardBackgroundImage(object|array|string|null $category): ?string
    {
        if (! is_object($category) && ! is_array($category)) {
            return null;
        }

        return self::mediaUrl(data_get($category, 'card_background_image') ?? data_get($category, 'card_background_image_url'));
    }

    public static function money(float|int|string|null $amount, ?string $currencySymbol = null): string
    {
        return ($currencySymbol ?: self::currencySymbol()).number_format((float) $amount, self::decimalDigits());
    }

    public static function currencySymbol(): string
    {
        return AppSetting::sanitizedCurrencySymbol();
    }

    public static function decimalDigits(): int
    {
        return AppSetting::currencyDecimals();
    }

    public static function couponDiscountLabel(object|array|null $coupon, string $percentageSuffix = 'off', bool $flatPrefix = false): string
    {
        $type = (string) data_get($coupon, 'discount_type', '');
        $value = (float) data_get($coupon, 'discount_value', 0);
        if (in_array($type, ['percentage', 'percent'], true)) return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'% '.$percentageSuffix;
        return ($flatPrefix ? 'Flat ' : '').self::money($value).' off';
    }

    public static function couponMinimumLabel(object|array|null $coupon): string
    {
        $minimum = (float) data_get($coupon, 'minimum_order_amount', 0);
        return $minimum > 0 ? 'On orders above '.self::money($minimum) : 'Available on eligible orders';
    }

    public static function ratingText(float|int|null $rating, int|null $count = null): string
    {
        return (float) $rating > 0 && (int) $count > 0 ? number_format((float) $rating, 1).' ★ · '.$count.' reviews' : 'New on platform';
    }
}
