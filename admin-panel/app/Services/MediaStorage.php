<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class MediaStorage
{
    public static function configure(): void
    {
        if (AppSetting::getValue('media_storage_driver', 'local') !== 's3') {
            $root = public_path('storage');
            self::ensureLocalRoot($root);

            Config::set('filesystems.disks.public', [
                'driver' => 'local',
                'root' => $root,
                'url' => rtrim((string) Config::get('app.url'), '/') . '/storage',
                'visibility' => 'public',
                'throw' => false,
                'report' => false,
            ]);
            return;
        }

        Config::set('filesystems.disks.public', [
            'driver' => 's3',
            'key' => AppSetting::getValue('media_s3_key', Config::get('filesystems.disks.s3.key')),
            'secret' => AppSetting::getValue('media_s3_secret', Config::get('filesystems.disks.s3.secret')),
            'region' => AppSetting::getValue('media_s3_region', Config::get('filesystems.disks.s3.region')),
            'bucket' => AppSetting::getValue('media_s3_bucket', Config::get('filesystems.disks.s3.bucket')),
            'url' => AppSetting::getValue('media_s3_url', Config::get('filesystems.disks.s3.url')) ?: null,
            'endpoint' => AppSetting::getValue('media_s3_endpoint', Config::get('filesystems.disks.s3.endpoint')) ?: null,
            'use_path_style_endpoint' => filter_var(
                AppSetting::getValue('media_s3_path_style', Config::get('filesystems.disks.s3.use_path_style_endpoint', false)),
                FILTER_VALIDATE_BOOLEAN
            ),
            'options' => [
                'CacheControl' => 'public, max-age=31536000, immutable',
            ],
            'throw' => false,
        ]);
    }

    public static function url(?string $path): ?string
    {
        $path = self::normalizePath($path, allowAbsoluteUrl: true);

        if ($path === null) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return $path;
        }

        self::configure();

        return Storage::disk('public')->url($path);
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        self::configure();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $versionedName = now()->format('YmdHis').'-'.Str::uuid().'.'.$extension;
        $path = trim($directory, '/').'/'.$versionedName;

        $options = [
            'CacheControl' => 'public, max-age=31536000, immutable',
        ];

        if (Config::get('filesystems.disks.public.driver') !== 's3') {
            $options['visibility'] = 'public';
        }

        $storedPath = Storage::disk('public')->putFileAs(
            trim($directory, '/'),
            $file,
            $versionedName,
            $options
        );

        if (! $storedPath) {
            throw new \RuntimeException('Unable to store uploaded media.');
        }

        return $storedPath;
    }

    public static function ensureLocalStorageReady(): void
    {
        self::ensureLocalRoot(public_path('storage'));
    }

    public static function delete(?string $path): void
    {
        $path = self::normalizePath($path);

        if ($path === null) {
            return;
        }

        self::configure();
        Storage::disk('public')->delete($path);
    }

    public static function exists(?string $path): bool
    {
        $path = self::normalizePath($path);

        if ($path === null) {
            return false;
        }

        self::configure();

        return Storage::disk('public')->exists($path);
    }

    public static function response(?string $path)
    {
        $path = self::normalizePath($path);

        abort_unless($path !== null, 404);

        self::configure();
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path);
    }

    public static function normalizePath(?string $path, bool $allowAbsoluteUrl = false): ?string
    {
        if (! is_string($path) || blank($path)) {
            return null;
        }

        $path = trim(str_replace('\\', '/', $path));

        if (Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return $allowAbsoluteUrl ? $path : null;
        }

        $path = preg_replace('#^public/#', '', $path);
        $path = preg_replace('#^/?storage/#', '', $path);
        $path = trim((string) $path, '/');

        return $path === '' ? null : $path;
    }

    private static function ensureLocalRoot(string $root): void
    {
        if (! File::isDirectory($root)) {
            File::ensureDirectoryExists($root, 0755, true);
        }
    }
}
