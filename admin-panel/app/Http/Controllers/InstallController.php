<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

class InstallController extends Controller
{
    private const LOCK_FILE = 'installed.lock';
    private const LICENSE_VERIFY_ENDPOINT = 'https://support.renjotech.in/api/v1/verify';

    public function show(Request $request)
    {
        $step = max(0, min(3, (int) $request->query('step', 0)));

        $licenseVerified = (bool) session('installer.license_verified', false);
        $databaseReady = (bool) session('installer.database_ready', false);

        // Once installed, only the one-time post-setup redirect to the step-3
        // completion screen (immediately after setupDatabase() marks the
        // instance installed, in the same session) is allowed through. Any
        // other visit to an already-installed instance goes to login instead.
        if ($this->isInstalled() && ! ($step === 3 && $databaseReady)) {
            return redirect()->route('login');
        }

        // The purchase code must be verified before the buyer can reach the
        // database / installation steps. Prerequisites cannot be skipped via URL.
        if ($step >= 2 && ! $licenseVerified) {
            return redirect()->route('install.show', ['step' => 1])
                ->withErrors(['activation_code' => 'Verify your purchase code before continuing.']);
        }

        if ($step >= 3 && ! $databaseReady) {
            return redirect()->route('install.show', ['step' => 2]);
        }

        return view('install.index', [
            'step' => $step,
            'requirements' => $this->requirements(),
            'licenseVerified' => $licenseVerified,
            'databaseReady' => $databaseReady,
            'defaultPackages' => [
                'customer' => 'com.example.app',
                'driver' => 'com.localgo.driver',
                'restaurant' => 'com.example.app_vendor',
            ],
        ]);
    }

    public function verifyLicense(Request $request)
    {
        abort_if($this->isInstalled(), 403, 'This instance is already installed.');

        $validated = $request->validate([
            'activation_code' => ['required', 'string', 'max:255'],
        ]);

        $purchaseCode = trim($validated['activation_code']);

        $verification = $this->verifyPurchaseCode($purchaseCode, $request);

        if (! $verification['verified']) {
            return back()
                ->withInput()
                ->withErrors([
                    'activation_code' => $verification['message'],
                ]);
        }

        session([
            'installer.license_verified' => true,
            'installer.purchase_code' => $purchaseCode,
            'installer.buyer_name' => $verification['buyer_name'],
            'installer.license_response' => $verification['response'],
        ]);

        return redirect()->route('install.show', ['step' => 2]);
    }

    public function setupDatabase(Request $request)
    {
        abort_if($this->isInstalled(), 403, 'This instance is already installed.');

        if (! session('installer.license_verified', false)) {
            return redirect()
                ->route('install.show', ['step' => 1])
                ->withErrors([
                    'activation_code' => 'Please verify your purchase code before configuring the database.',
                ]);
        }

        $validated = $request->validate([
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'db_name' => ['required', 'string', 'max:255'],
            'db_user' => ['required', 'string', 'max:255'],
            'db_pass' => ['nullable', 'string', 'max:255'],
            'app_url' => ['required', 'url', 'max:255'],
        ]);

        try {
            $this->testDatabaseConnection($validated);
            $this->writeEnvFile($validated, $request);
            $this->applyRuntimeDatabaseConfig($validated);

            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('db:seed', ['--force' => true]);
        } catch (Throwable $e) {
            return back()->withErrors([
                'db_name' => $e->getMessage(),
            ]);
        }

        if (class_exists(AppSetting::class)) {
            AppSetting::setValue('purchase_code_verified', '1');
            AppSetting::setValue('purchase_code', session('installer.purchase_code', ''));
            AppSetting::setValue('purchase_buyer_name', session('installer.buyer_name', ''));
            AppSetting::setValue('purchase_code_verified_at', now()->toDateTimeString());
            AppSetting::setValue('purchase_access_checked_at', now()->toDateTimeString());
        }

        session(['installer.database_ready' => true]);
        $this->markInstalled();

        return redirect()->route('install.show', ['step' => 3]);
    }

    public function complete(Request $request)
    {
        if (! $this->isInstalled()) {
            return redirect()->route('install.show');
        }

        return redirect()->route('login');
    }

    private function requirements(): array
    {
        $extensions = ['bcmath', 'ctype', 'curl', 'fileinfo', 'json', 'mbstring', 'openssl', 'pdo', 'tokenizer', 'xml'];

        return [
            'php_version' => PHP_VERSION,
            'php_ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'extensions' => array_map(static function (string $extension): array {
                return [
                    'name' => $extension,
                    'loaded' => extension_loaded($extension),
                ];
            }, $extensions),
            'writable_storage' => is_writable(storage_path()),
            'writable_bootstrap_cache' => is_writable(base_path('bootstrap/cache')),
        ];
    }

    private function testDatabaseConnection(array $validated): void
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $validated['db_host'],
            (int) $validated['db_port'],
            $validated['db_name']
        );

        new \PDO($dsn, $validated['db_user'], (string) ($validated['db_pass'] ?? ''), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
    }

    private function writeEnvFile(array $validated, Request $request): void
    {
        $envPath = base_path('.env');
        $content = File::exists($envPath)
            ? File::get($envPath)
            : File::get(base_path('.env.example'));

        $replacements = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $request->getSchemeAndHttpHost(),
            // A leftover "your-domain.com" here makes browsers reject the session cookie ("419 Page Expired").
            'SESSION_DOMAIN' => 'null',
            'SANCTUM_STATEFUL_DOMAINS' => $request->getHttpHost(),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $validated['db_host'],
            'DB_PORT' => (string) $validated['db_port'],
            'DB_DATABASE' => $validated['db_name'],
            'DB_USERNAME' => $validated['db_user'],
            'DB_PASSWORD' => (string) ($validated['db_pass'] ?? ''),
        ];

        foreach ($replacements as $key => $value) {
            $pattern = '/^' . preg_quote($key, '/') . '=.*/m';
            $line = $key . '=' . $this->formatEnvValue($value);

            if (preg_match($pattern, $content) === 1) {
                $content = preg_replace($pattern, $line, $content);
            } else {
                $content = rtrim($content) . PHP_EOL . $line . PHP_EOL;
            }
        }

        File::put($envPath, $content);
    }

    private function applyRuntimeDatabaseConfig(array $validated): void
    {
        config([
            // The .env written above only applies from the next request. Without this the migrations and seeders below
            // run against the default connection of *this* request (sqlite) and the MySQL database stays empty.
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $validated['db_host'],
            'database.connections.mysql.port' => $validated['db_port'],
            'database.connections.mysql.database' => $validated['db_name'],
            'database.connections.mysql.username' => $validated['db_user'],
            'database.connections.mysql.password' => $validated['db_pass'] ?? '',
        ]);

        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    private function markInstalled(): void
    {
        File::put(storage_path('app/' . self::LOCK_FILE), now()->toIso8601String());
    }

    private function isInstalled(): bool
    {
        return File::exists(storage_path('app/' . self::LOCK_FILE));
    }

    private function verifyPurchaseCode(string $purchaseCode, Request $request): array
    {
        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->asForm()
                ->post(self::LICENSE_VERIFY_ENDPOINT, [
                    'purchase_code' => $purchaseCode,
                    'activation_code' => $purchaseCode,
                    'domain' => $request->getHost(),
                    'app_url' => $request->getSchemeAndHttpHost(),
                ]);
        } catch (Throwable $e) {
            return [
                'verified' => false,
                'message' => 'Unable to contact the purchase verification server. Please try again.',
                'buyer_name' => '',
                'response' => [],
            ];
        }

        $body = $response->json();
        $data = is_array($body) ? $body : [];

        if (! $response->successful() || ! $this->verificationResponseIsApproved($data)) {
            return [
                'verified' => false,
                'message' => $this->verificationFailureMessage($data, $response->status()),
                'buyer_name' => '',
                'response' => $data,
            ];
        }

        return [
            'verified' => true,
            'message' => $this->verificationMessage($data, 'Purchase code verified successfully.'),
            'buyer_name' => $this->verificationBuyerName($data),
            'response' => $data,
        ];
    }

    private function verificationResponseIsApproved(array $data): bool
    {
        return $this->verificationApprovalValue($data) === true;
    }

    private function verificationApprovalValue(array $data): ?bool
    {
        $approved = false;

        foreach (['success', 'valid', 'verified'] as $key) {
            if (array_key_exists($key, $data)) {
                $value = filter_var($data[$key], FILTER_VALIDATE_BOOLEAN);

                if ($value === false) {
                    return false;
                }

                $approved = true;
            }
        }

        if (array_key_exists('status', $data)) {
            $status = $data['status'];

            if (is_bool($status)) {
                if ($status === false) {
                    return false;
                }

                $approved = true;
            }

            if (is_numeric($status)) {
                if ((int) $status >= 400) {
                    return false;
                }

                if ((int) $status >= 200 && (int) $status < 300) {
                    $approved = true;
                }
            } elseif (in_array(strtolower((string) $status), ['failed', 'failure', 'invalid', 'blocked', 'error'], true)) {
                return false;
            } elseif (in_array(strtolower((string) $status), ['success', 'valid', 'verified', 'active', 'ok'], true)) {
                $approved = true;
            }
        }

        if (isset($data['data']) && is_array($data['data'])) {
            $nested = $this->verificationApprovalValue($data['data']);

            if ($nested === false) {
                return false;
            }

            if ($nested === true) {
                $approved = true;
            }
        }

        return $approved ? true : null;
    }

    private function verificationFailureMessage(array $data, int $status): string
    {
        return $this->verificationMessage(
            $data,
            $status > 0
                ? "Purchase verification failed with status {$status}."
                : 'Purchase verification failed.'
        );
    }

    private function verificationMessage(array $data, string $default): string
    {
        foreach (['message', 'error', 'reason'] as $key) {
            if (! empty($data[$key]) && is_string($data[$key])) {
                return $data[$key];
            }
        }

        if (isset($data['data']) && is_array($data['data'])) {
            return $this->verificationMessage($data['data'], $default);
        }

        return $default;
    }

    private function verificationBuyerName(array $data): string
    {
        foreach (['buyer', 'buyer_name', 'customer', 'username'] as $key) {
            if (! empty($data[$key]) && is_string($data[$key])) {
                return $data[$key];
            }
        }

        if (isset($data['data']) && is_array($data['data'])) {
            return $this->verificationBuyerName($data['data']);
        }

        return '';
    }

    private function formatEnvValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/\s/', $value) === 1 || str_contains($value, '#')) {
            return '"' . str_replace('"', '\"', $value) . '"';
        }

        return $value;
    }
}
