<?php
namespace App\Services;

use DOMDocument;
use DOMXPath;

class TranslationExtractor
{
    public function extractFromViews(string $viewsPath = null): array
    {
        $viewsPath = $viewsPath ?: resource_path('views');
        $files = $this->getBladeFiles($viewsPath);
        $translations = [];

        foreach ($files as $file) {
            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            $clean = $this->cleanBlade($content);
            $texts = $this->extractTextNodes($clean);

            foreach ($texts as $text) {
                $text = $this->normalizeText($text);
                if ($text === '') {
                    continue;
                }
                if ($this->shouldIgnore($text)) {
                    continue;
                }
                $key = $this->translationKey($text);
                if (!array_key_exists($key, $translations)) {
                    $translations[$key] = $text;
                }
            }
        }

        return $translations;
    }

    protected function getBladeFiles(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
        foreach ($iterator as $file) {
            if ($file->isFile() && preg_match('/\.blade\.php$/', $file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }

    protected function cleanBlade(string $content): string
    {
        // Remove script and style blocks to ignore JS/CSS before parsing text.
        $content = preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $content);
        $content = preg_replace('/<style\b[^>]*>[\s\S]*?<\/style>/i', '', $content);

        // Remove Blade comments {{-- ... --}}
        $content = preg_replace('/{{--.*?--}}/s', '', $content);

        // Remove Blade/PHP code blocks entirely.
        $content = preg_replace('/@php\b[\s\S]*?@endphp/s', '', $content);
        $content = preg_replace('/@verbatim\b[\s\S]*?@endverbatim/s', '', $content);
        $content = preg_replace('/@push\b[\s\S]*?@endpush/s', '', $content);
        $content = preg_replace('/@once\b[\s\S]*?@endonce/s', '', $content);

        // Remove PHP tags
        $content = preg_replace('/<\?(?:php)?[\s\S]*?\?>/s', '', $content);

        // Remove Blade echoes {{ ... }} and {!! ... !!}
        $content = preg_replace('/\{!!.*?!!\}/s', '', $content);
        $content = preg_replace('/\{\{.*?\}\}/s', '', $content);

        // Remove @directives and their simple arguments.
        $content = preg_replace('/@\w+(?:\s*\((?:[^()]++|(?R))*\))?/u', '', $content);

        // Remove HTML comments
        $content = preg_replace('/<!--.*?-->/s', '', $content);

        return $content;
    }

    protected function extractTextNodes(string $html): array
    {
        libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        // Wrap in a basic document to allow fragments
        $doc->loadHTML('<?xml encoding="utf-8" ?><!doctype html><html><body>' . $html . '</body></html>');
        $xpath = new DOMXPath($doc);
        $nodes = $xpath->query('//text()[normalize-space(.) != ""]');
        $texts = [];
        foreach ($nodes as $node) {
            $parentName = $node->parentNode ? $node->parentNode->nodeName : '';
            // ignore script/style/textareas that might remain
            if (in_array(strtolower($parentName), ['script', 'style', 'textarea'])) {
                continue;
            }
            $texts[] = $node->nodeValue;
        }

        foreach ($this->extractAttributeTexts($html) as $attributeText) {
            $texts[] = $attributeText;
        }

        return $texts;
    }

    protected function extractAttributeTexts(string $html): array
    {
        $texts = [];
        preg_match_all('/\s(?:placeholder|title|alt|aria-label|aria-placeholder|data-title|data-label)\s*=\s*(["\'])(.*?)\1/isu', $html, $matches);

        foreach ($matches[2] ?? [] as $value) {
            $value = html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8');
            if (trim($value) !== '') {
                $texts[] = $value;
            }
        }

        return $texts;
    }

    protected function shouldIgnore(string $text): bool
    {
        // Ignore strings that look like code, JS vars, CSS, or simple punctuation/numbers
        $trim = trim($text);
        if ($trim === '') {
            return true;
        }
        // ignore if contains PHP tags or arrow operator
        if (strpos($trim, '<?') !== false || strpos($trim, '->') !== false) {
            return true;
        }
        if (preg_match('/(\$[A-Za-z_]|\\\\|=>|::|\b(?:function|return|foreach|endif|endforeach|isset|empty|route|asset|url|json_encode|json_decode)\b|\)\s*[;,]?$)/i', $trim)) {
            return true;
        }
        if (preg_match('/^[A-Za-z0-9_.$\[\]\'"(),\s\\\\:;|?<>!=+-]+$/', $trim)
            && preg_match('/[$\\\\()=;{}<>]|\b(?:App|Models|route|asset|json|request|config)\b/i', $trim)) {
            return true;
        }
        // ignore if looks like a JS variable assignment
        if (preg_match("/^[\\$\\w\\[\\]\"'\\.\\s=:;]+$/", $trim)) {
            // still allow normal words; quick heuristic: if contains '=' or ';' treat as code
            if (strpos($trim, '=') !== false || strpos($trim, ';') !== false) {
                return true;
            }
        }
        // ignore if purely numeric or punctuation
        if (preg_match('/^[\p{P}\p{S}\d\s]+$/u', $trim)) {
            return true;
        }
        return false;
    }

    protected function normalizeText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    protected function translationKey(string $text): string
    {
        return 'auto_' . substr(md5($this->normalizeText($text)), 0, 8);
    }

    public function saveJson(string $locale, array $translations, string $path = null): string
    {
        $json = json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($path) {
            $out = $path;
        } else {
            $outDir = resource_path('lang');
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0755, true);
            }
            $out = $outDir . DIRECTORY_SEPARATOR . $locale . '.json';
        }
        file_put_contents($out, $json);
        return $out;
    }
}
