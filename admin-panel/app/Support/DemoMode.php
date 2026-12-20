<?php

namespace App\Support;

class DemoMode
{
    /**
     * Substrings that mark a settings key as credential-like. Deliberately broad
     * (matched against every gateway credential added across this app — API keys,
     * secrets, passwords, tokens, hashes, usernames) rather than an exhaustive
     * per-field list, so a newly added gateway's credentials are redacted
     * automatically without needing this list maintained in lockstep.
     */
    private const SENSITIVE_NEEDLES = [
        'secret', 'password', 'passwd', 'token', 'credential', 'key', 'hash', 'username',
    ];

    public static function isActive(): bool
    {
        return (bool) config('app.demo_mode');
    }

    /** Site-wide demo mode, or the signed-in user is one of the view-only demo accounts. */
    public static function appliesToCurrentUser(): bool
    {
        if (self::isActive()) {
            return true;
        }

        $user = auth()->user();

        return $user && method_exists($user, 'isDemoAccount') && $user->isDemoAccount();
    }

    public static function isSensitiveKey(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::SENSITIVE_NEEDLES as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Redact sensitive values out of a flat [key => value] settings array
     * (the shape AppSetting::all()->pluck('value', 'key') produces) before it's
     * handed to a view. No-op when demo mode is off.
     */
    public static function redactSettings(array $settings): array
    {
        if (! self::appliesToCurrentUser()) {
            return $settings;
        }

        foreach ($settings as $key => $value) {
            if (self::isSensitiveKey((string) $key)) {
                $settings[$key] = '';
            }
        }

        return $settings;
    }

    /**
     * Redact every value in a gateway credentials array (e.g. PayoutSetting::credentials)
     * before it's handed to a view. No-op when demo mode is off.
     */
    public static function redactCredentials(?array $credentials): array
    {
        if (! self::appliesToCurrentUser() || empty($credentials)) {
            return $credentials ?? [];
        }

        return array_map(static fn () => '', $credentials);
    }
}
