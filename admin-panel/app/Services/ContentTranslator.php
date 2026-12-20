<?php

namespace App\Services;

use App\Models\ContentTranslation;
use Illuminate\Support\Facades\Cache;

/**
 * Translates the text the admin writes, inside API responses, using the phrase table. Only exact phrases that have a
 * translation are replaced, so names and numbers are never altered by accident. Phrases that are still English are
 * collected so the admin can translate them.
 */
class ContentTranslator
{
    /** JSON keys that hold text a customer reads. */
    public const KEYS = [
        'title', 'subtitle', 'name', 'label', 'cta_text', 'tag', 'pill', 'headline', 'description', 'short_description',
        'message', 'header_label', 'section_title', 'see_all_label', 'badge', 'eta_text', 'tagline', 'cta', 'text',
    ];

    public static function supported(?string $code): bool
    {
        return $code !== null && isset(ContentTranslation::LANGUAGES[$code]);
    }

    /** Two-letter code from an Accept-Language value such as "hi" or "hi-IN,hi;q=0.9". */
    public static function languageFrom(?string $header): ?string
    {
        $code = strtolower(substr(trim((string) $header), 0, 2));

        return self::supported($code) ? $code : null;
    }

    /** @return array<string, string> source hash => translation */
    public function table(string $lang): array
    {
        return Cache::remember("content_tr_{$lang}", 600, fn () => ContentTranslation::query()
            ->whereNotNull($lang)->where($lang, '!=', '')
            ->pluck($lang, 'source_hash')->all());
    }

    /** @return array<string, true> hashes already collected */
    private function known(): array
    {
        return Cache::remember('content_tr_known', 600, fn () => ContentTranslation::query()->pluck('source_hash')->flip()->map(fn () => true)->all());
    }

    public static function forget(): void
    {
        foreach (array_keys(ContentTranslation::LANGUAGES) as $l) {
            Cache::forget("content_tr_{$l}");
        }
        Cache::forget('content_tr_known');
    }

    public function translate(mixed $data, string $lang): mixed
    {
        $table = $this->table($lang);
        $known = $this->known();
        $new = [];
        $out = $this->walk($data, $table, $known, $new);
        if ($new) {
            $this->collect($new);
        }

        return $out;
    }

    private function walk(mixed $node, array $table, array $known, array &$new): mixed
    {
        // Objects stay objects (an empty {} must not turn into []), so walk both without changing their shape.
        if (is_object($node)) {
            foreach (get_object_vars($node) as $k => $v) {
                $node->{$k} = $this->visit((string) $k, $v, $table, $known, $new);
            }

            return $node;
        }
        if (! is_array($node)) {
            return $node;
        }
        foreach ($node as $k => $v) {
            $node[$k] = $this->visit($k, $v, $table, $known, $new);
        }

        return $node;
    }

    private function visit(int|string $k, mixed $v, array $table, array $known, array &$new): mixed
    {
        if (is_array($v) || is_object($v)) {
            return $this->walk($v, $table, $known, $new);
        }
        if (is_string($k) && is_string($v) && in_array($k, self::KEYS, true) && $this->looksLikeText($v)) {
            $hash = ContentTranslation::hashOf($v);
            if (isset($table[$hash])) {
                return $table[$hash];
            }
            if (! isset($known[$hash])) {
                $new[$hash] = trim($v);
            }
        }

        return $v;
    }

    private function looksLikeText(string $v): bool
    {
        $v = trim($v);
        if ($v === '' || mb_strlen($v) > 300 || ! preg_match('/[A-Za-z]{2,}/', $v)) {
            return false;
        }

        return ! preg_match('#^(https?://|/|[\w.\-]+@[\w.\-]+$|[\w\-]+\.(png|jpe?g|webp|svg|gif)$)#i', $v);
    }

    private function collect(array $new): void
    {
        $now = now();
        $rows = [];
        foreach (array_slice($new, 0, 200, true) as $hash => $text) {
            $rows[] = ['source_hash' => $hash, 'source' => $text, 'hits' => 1, 'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        }
        try {
            ContentTranslation::query()->insertOrIgnore($rows);
            Cache::forget('content_tr_known');
        } catch (\Throwable) {
            // collecting phrases must never break an API response
        }
    }
}
