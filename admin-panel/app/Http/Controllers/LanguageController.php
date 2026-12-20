<?php
namespace App\Http\Controllers;

use App\Helpers\LanguageHelper;
use App\Models\AppSetting;
use App\Services\TranslationExtractor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class LanguageController extends Controller
{
    public function index()
    {
        $registry = $this->registry();
        $files = array_keys(LanguageHelper::getSupportedLanguages());

        return view('languages.manage', ['registry' => $registry, 'files' => $files]);
    }

    public function switch(string $language)
    {
        if (! LanguageHelper::isSupported($language)) {
            return back()->with('error', 'Language not found');
        }

        $language = LanguageHelper::normalizeLanguage($language);
        LanguageHelper::setLanguage($language);
        app()->setLocale($language);

        return back()->with('success', 'Language updated successfully.');
    }

    public function list()
    {
        $languages = collect(LanguageHelper::getSupportedLanguages())
            ->map(fn (array $language, string $code) => [
                'code' => $code,
                'locale' => $language['locale'] ?? $code,
                'name' => $language['name'] ?? strtoupper($code),
                'native_name' => $language['native'] ?? $language['name'] ?? strtoupper($code),
                'native' => $language['native'] ?? $language['name'] ?? strtoupper($code),
                'flag' => $language['flag'] ?? 'GL',
                'rtl' => (bool) ($language['rtl'] ?? false),
                'active' => (bool) ($language['active'] ?? true),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'default' => LanguageHelper::getDefaultLanguage(),
            'current' => LanguageHelper::getCurrentLanguage(),
            'languages' => $languages,
            'data' => [
                'default' => LanguageHelper::getDefaultLanguage(),
                'current' => LanguageHelper::getCurrentLanguage(),
                'languages' => $languages,
            ],
        ]);
    }

    public function getTranslations(?string $language = null)
    {
        $language = LanguageHelper::normalizeLanguage($language ?? LanguageHelper::getCurrentLanguage());
        $info = LanguageHelper::getLanguageInfo($language) ?? [];

        $translations = LanguageHelper::getAllTranslations($language);

        return response()->json([
            'success' => true,
            'language' => $language,
            'rtl' => (bool) ($info['rtl'] ?? false),
            'translations' => $translations,
            'data' => [
                'language' => $language,
                'rtl' => (bool) ($info['rtl'] ?? false),
                'translations' => $translations,
            ],
        ]);
    }

    public function download(string $locale)
    {
        $locale = $this->sanitizeLocale($locale);
        $path = $this->languageFilePath($locale);
        if (!file_exists($path)) {
            return redirect()->back()->with('error', 'Language file not found');
        }
        return response()->download($path, $locale . '.json', ['Content-Type' => 'application/json']);
    }

    public function extractDownload(Request $request, TranslationExtractor $extractor)
    {
        $locale = $this->sanitizeLocale((string) $request->input('locale', 'en'));
        $translations = $extractor->extractFromViews(resource_path('views'));

        return response()->streamDownload(function () use ($translations) {
            echo json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $locale . '-extracted.json', ['Content-Type' => 'application/json']);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:json,txt',
            'locale' => 'nullable|string|max:20',
            'name' => 'nullable|string|max:80',
            'native' => 'nullable|string|max:80',
            'flag' => 'nullable|string|max:8',
            'activate' => 'nullable|boolean',
            'rtl' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $locale = $this->sanitizeLocale($request->input('locale') ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $activate = (bool) $request->input('activate');
        $rtl = (bool) $request->input('rtl');

        $content = file_get_contents($file->getRealPath());
        $data = json_decode($content, true);
        if (!is_array($data)) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Uploaded file is not valid JSON'], 422);
            }
            return redirect()->back()->with('error', 'Uploaded file is not valid JSON');
        }

        $outDir = resource_path('lang' . DIRECTORY_SEPARATOR . $locale);
        if (! is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        $outPath = $outDir . DIRECTORY_SEPARATOR . 'messages.json';
        file_put_contents($outPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // Keep a root-level JSON copy for older tooling/download links.
        file_put_contents(resource_path('lang' . DIRECTORY_SEPARATOR . $locale . '.json'), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $registry = $this->registry();
        $found = false;
        foreach ($registry as &$entry) {
            if (($entry['locale'] ?? '') === $locale) {
                $entry['name'] = $request->input('name') ?: ($entry['name'] ?? strtoupper($locale));
                $entry['native'] = $request->input('native') ?: ($entry['native'] ?? $entry['name']);
                $entry['flag'] = strtoupper((string) ($request->input('flag') ?: ($entry['flag'] ?? Str::upper(Str::substr($locale, 0, 2)))));
                $entry['rtl'] = $rtl;
                $entry['active'] = true;
                $found = true;
                break;
            }
        }
        unset($entry);
        if (!$found) {
            $registry[] = [
                'locale' => $locale,
                'name' => $request->input('name') ?: strtoupper($locale),
                'native' => $request->input('native') ?: ($request->input('name') ?: strtoupper($locale)),
                'flag' => strtoupper((string) ($request->input('flag') ?: Str::substr($locale, 0, 2))),
                'rtl' => $rtl,
                'active' => true,
            ];
        }
        $this->writeRegistry($registry);

        if ($activate) {
            AppSetting::updateOrCreate(['key' => 'app_language'], ['value' => $locale, 'type' => 'string']);
            LanguageHelper::setLanguage($locale);
            Cache::forget('app_settings');
        }
        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        if ($request->filled('redirect_to') && \Illuminate\Support\Facades\Route::has($request->input('redirect_to'))) {
            return redirect()->route($request->input('redirect_to'))->with('success', 'Language uploaded successfully');
        }

        return redirect()->back()->with('success', 'Language uploaded successfully');
    }

    public function destroy(Request $request, string $locale)
    {
        $locale = $this->sanitizeLocale($locale);

        if ($locale === 'en') {
            return $this->deleteResponse($request, false, 'English is the base fallback language and cannot be deleted.');
        }

        $registry = collect($this->registry())
            ->reject(fn (array $entry) => ($entry['locale'] ?? '') === $locale)
            ->values()
            ->all();
        $this->writeRegistry($registry);

        File::delete(resource_path('lang' . DIRECTORY_SEPARATOR . $locale . '.json'));
        File::deleteDirectory(resource_path('lang' . DIRECTORY_SEPARATOR . $locale));

        if (LanguageHelper::getDefaultLanguage() === $locale || AppSetting::getValue('app_language') === $locale) {
            AppSetting::updateOrCreate(['key' => 'app_language'], ['value' => 'en', 'type' => 'string']);
        }

        Cache::forget('app_settings');

        return $this->deleteResponse($request, true, 'Language deleted successfully.');
    }

    private function registry(): array
    {
        $path = resource_path('lang' . DIRECTORY_SEPARATOR . 'languages.json');
        if (! file_exists($path)) {
            return [];
        }

        $decoded = json_decode(file_get_contents($path), true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function writeRegistry(array $registry): void
    {
        $dir = resource_path('lang');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        file_put_contents($dir . DIRECTORY_SEPARATOR . 'languages.json', json_encode(array_values($registry), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function sanitizeLocale(string $locale): string
    {
        $locale = trim($locale) ?: 'en';
        $locale = preg_replace('/[^A-Za-z0-9_-]/', '', $locale) ?: 'en';

        return Str::lower($locale);
    }

    private function languageFilePath(string $locale): string
    {
        $nested = resource_path("lang/{$locale}/messages.json");

        return file_exists($nested)
            ? $nested
            : resource_path('lang' . DIRECTORY_SEPARATOR . $locale . '.json');
    }

    private function deleteResponse(Request $request, bool $success, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $success, 'message' => $message], $success ? 200 : 422);
        }

        return redirect()->back()->with($success ? 'success' : 'error', $message);
    }
}
