<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\FirebaseHelper;
use App\Helpers\LanguageHelper;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AssistantToolCall;
use App\Models\AssistantUsageLog;
use App\Services\GeminiLiveGatewayService;
use App\Services\MediaStorage;
use App\Support\DemoMode;
use App\Support\GatewayRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;

class SettingController extends Controller
{
    public function index()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.index', compact('settings'));
    }

    public function homepage()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.homepage', compact('settings'));
    }

    public function privacy()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $documents = $this->legalDocuments($settings);

        return view('admin.settings.privacy', compact('settings', 'documents'));
    }

    public function createLegalContent()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $documents = $this->legalDocuments($settings);
        $availableDocuments = $documents->where('has_content', false)->values();

        return view('admin.settings.legal.create', compact('settings', 'documents', 'availableDocuments'));
    }

    public function storeLegalContent(Request $request)
    {
        $definitions = $this->legalDocumentDefinitions();

        $request->validate([
            'document' => ['required', 'string', Rule::in(array_keys($definitions))],
            'content' => 'required|string',
            'legal_contact_email' => 'nullable|email|max:255',
        ]);

        $slug = $request->input('document');
        $key = $definitions[$slug]['key'];

        AppSetting::setValue($key, $this->sanitizeAdminHtml($request->input('content')));

        if ($request->filled('legal_contact_email')) {
            AppSetting::setValue('legal_contact_email', $request->input('legal_contact_email'));
        }

        return redirect()->route('admin.settings.privacy.show', $slug)
            ->with('success', 'Legal content saved successfully!');
    }

    public function showLegalContent(string $document)
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $document = $this->legalDocument($document, $settings);

        return view('admin.settings.legal.show', compact('document'));
    }

    public function editLegalContent(string $document)
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $document = $this->legalDocument($document, $settings);

        return view('admin.settings.legal.edit', compact('document', 'settings'));
    }

    public function updateLegalContent(Request $request, string $document)
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $document = $this->legalDocument($document, $settings);

        $request->validate([
            'content' => 'required|string',
            'legal_contact_email' => 'nullable|email|max:255',
        ]);

        AppSetting::setValue($document['key'], $this->sanitizeAdminHtml($request->input('content')));

        if ($request->filled('legal_contact_email')) {
            AppSetting::setValue('legal_contact_email', $request->input('legal_contact_email'));
        }

        return redirect()->route('admin.settings.privacy.show', $document['slug'])
            ->with('success', 'Legal content updated successfully!');
    }

    public function destroyLegalContent(string $document)
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $document = $this->legalDocument($document, $settings);

        AppSetting::setValue($document['key'], '');

        return redirect()->route('admin.settings.privacy')
            ->with('success', 'Legal content deleted successfully!');
    }

    private function sanitizeAdminHtml(string $value): string
    {
        $value = preg_replace('/<\s*(script|style|iframe|object|embed|link|meta)[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/i', '', $value);
        $value = preg_replace('/<\s*(script|style|iframe|object|embed|link|meta)[^>]*\/?\s*>/i', '', $value);
        $value = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $value);
        $value = preg_replace('/\s+(href|src)\s*=\s*("|\')\s*javascript:[\s\S]*?\2/i', '', $value);
        $value = preg_replace('/\s+(href|src)\s*=\s*javascript:[^\s>]+/i', '', $value);

        return $value ?? '';
    }

    public function driverAssignment()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.driver-assignment', compact('settings'));
    }

    public function communication()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.communication', compact('settings'));
    }

    public function notifications()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $firebaseDiagnostics = (new FirebaseHelper())->diagnostics();

        return view('admin.settings.notifications', compact('settings', 'firebaseDiagnostics'));
    }

    public function assistant()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.assistant', compact('settings'));
    }

    public function assistantErrorLogs()
    {
        $toolErrors = AssistantToolCall::with(['user:id,name,email', 'session:id,uuid'])
            ->where('status', 'failed')
            ->latest()
            ->paginate(25, ['*'], 'tools_page');
        $usageErrors = AssistantUsageLog::with(['user:id,name,email', 'session:id,uuid'])
            ->where(function ($query) {
                $query->where('event', 'like', '%failed%')
                    ->orWhere('event', 'like', '%error%')
                    ->orWhere('event', 'like', '%denied%');
            })
            ->latest()
            ->paginate(25, ['*'], 'usage_page');

        return view('admin.settings.assistant-error-logs', compact('toolErrors', 'usageErrors'));
    }

    public function testAssistantGemini(GeminiLiveGatewayService $gemini)
    {
        $result = $gemini->testConnection();
        $message = $result['message'];
        if (! empty($result['models'])) {
            $message .= ' Available models: ' . implode(', ', $result['models']);
        }

        return back()->with($result['ok'] ? 'success' : 'error', $message);
    }

    public function branding()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.branding', compact('settings'));
    }

    public function invoiceTemplate()
    {
        $settings = AppSetting::all()->pluck('value', 'key')->toArray();

        return view('admin.settings.invoice-template', compact('settings'));
    }

    public function updateInvoiceTemplate(Request $request)
    {
        $validated = $request->validate([
            'invoice_title' => ['required', 'string', 'max:120'],
            'invoice_tagline' => ['nullable', 'string', 'max:255'],
            'invoice_company_address' => ['nullable', 'string', 'max:1000'],
            'invoice_company_phone' => ['nullable', 'string', 'max:80'],
            'invoice_company_email' => ['nullable', 'email', 'max:255'],
            'invoice_footer_note' => ['nullable', 'string', 'max:1000'],
            'invoice_accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        foreach ($validated as $key => $value) {
            AppSetting::setValue($key, $value ?? '');
        }

        return redirect()->route('admin.settings.invoice-template')
            ->with('success', 'Invoice template saved successfully.');
    }

    public function payment()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $paymentProviders = GatewayRegistry::paymentProviders();
        $payoutProviders = GatewayRegistry::payoutProviders();
        $customerGatewayProviders = GatewayRegistry::customerSelectablePaymentProviders();

        return view('admin.settings.payment', compact('settings', 'paymentProviders', 'payoutProviders', 'customerGatewayProviders'));
    }

    public function cron()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.cron', [
            'settings' => $settings,
            'cronCommand' => PHP_OS_FAMILY === 'Windows'
                ? $this->windowsSchedulerCommand()
                : $this->schedulerCronCommand(),
            'scheduledTasks' => $this->scheduledTasks(),
            'canInstallCron' => class_exists(Process::class) && function_exists('proc_open'),
        ]);
    }

    public function installCron()
    {
        if (!class_exists(Process::class) || !function_exists('proc_open')) {
            return back()->with('error', 'This server has disabled process creation, so it cannot install scheduled tasks automatically. Ask the hosting provider to enable proc_open.');
        }

        try {
            $message = PHP_OS_FAMILY === 'Windows'
                ? $this->installWindowsScheduler()
                : $this->installUnixScheduler();
        } catch (\Throwable $exception) {
            return back()->with('error', 'Scheduler install failed: ' . $exception->getMessage());
        }

        AppSetting::updateOrCreate(
            ['key' => 'cron_installed_at'],
            ['value' => now()->toDateTimeString(), 'type' => 'string']
        );
        Cache::forget('app_settings');
        AppSetting::forgetMemo();

        return back()->with('success', $message);
    }

    private function installWindowsScheduler(): string
    {
        $process = new Process([
            'schtasks.exe',
            '/Create',
            '/TN',
            'Swaad Laravel Scheduler',
            '/TR',
            $this->windowsTaskRunCommand(),
            '/SC',
            'MINUTE',
            '/MO',
            '1',
            '/F',
        ]);
        $process->setTimeout(30);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput() ?: $process->getOutput()));
        }

        return 'Windows scheduled task installed successfully and will run every minute.';
    }

    private function installUnixScheduler(): string
    {
        $cronLine = $this->schedulerCronCommand();
        $listProcess = new Process(['crontab', '-l']);
        $listProcess->setTimeout(15);
        $listProcess->run();
        $current = $listProcess->isSuccessful() ? $listProcess->getOutput() : '';

        if (str_contains($current, $cronLine)) {
            return 'Cron job is already installed.';
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'swaad-cron-');
        if ($tempPath === false) {
            throw new \RuntimeException('Unable to create a temporary crontab file.');
        }

        try {
            File::put($tempPath, rtrim($current) . PHP_EOL . $cronLine . PHP_EOL);
            $installProcess = new Process(['crontab', $tempPath]);
            $installProcess->setTimeout(30);
            $installProcess->run();

            if (!$installProcess->isSuccessful()) {
                throw new \RuntimeException(trim($installProcess->getErrorOutput() ?: $installProcess->getOutput()));
            }
        } finally {
            File::delete($tempPath);
        }

        return 'Cron job installed successfully and will run every minute.';
    }

    public function map()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        if (empty($settings['google_maps_api_key']) && ! empty($settings['google_maps_key'])) {
            $settings['google_maps_api_key'] = $settings['google_maps_key'];
        }

        return view('admin.settings.map', compact('settings'));
    }

    public function storage()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.storage', compact('settings'));
    }

    public function language()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());
        $supportedLanguages = LanguageHelper::getSupportedLanguages();
        $defaultLanguage = $settings['app_language'] ?? LanguageHelper::getDefaultLanguage();
        $defaultLanguage = LanguageHelper::normalizeLanguage($defaultLanguage);
        $storageMode = $settings['language_storage_mode'] ?? LanguageHelper::getStorageMode();
        $storageMode = in_array($storageMode, ['cookie', 'session', 'database'], true) ? $storageMode : 'cookie';

        return view('admin.settings.language', compact('settings', 'supportedLanguages', 'defaultLanguage', 'storageMode'));
    }

    public function createLanguage()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.language-create', compact('settings'));
    }
    public function parcel()
    {
        $settings = DemoMode::redactSettings(AppSetting::all()->pluck('value', 'key')->toArray());

        return view('admin.settings.parcel', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'site_name' => 'nullable|string|max:255',
            'site_description' => 'nullable|string|max:2000',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'media_storage_driver' => 'nullable|in:local,s3',
            'media_s3_key' => 'nullable|string|max:255',
            'media_s3_secret' => 'nullable|string|max:255',
            'media_s3_region' => 'nullable|string|max:100',
            'media_s3_bucket' => 'nullable|string|max:255',
            'media_s3_url' => 'nullable|url|max:500',
            'media_s3_endpoint' => 'nullable|url|max:500',
            'media_s3_path_style' => 'nullable|in:0,1',
            'firebase_service_account_json' => 'nullable|file|max:4096',
            'max_driver_assignment_attempts' => 'nullable|integer|min:1|max:200',
            'max_active_orders_per_driver' => 'nullable|integer|min:1|max:50',
            'driver_route_match_radius_km' => 'nullable|numeric|min:0.5|max:25',
            'ride_auto_assignment_enabled' => 'nullable|in:0,1',
            'ride_auto_assignment_radius_km' => 'nullable|numeric|min:0.1|max:200',
            'ride_max_active_bookings_per_driver' => 'nullable|integer|min:1|max:50',
            'driver_minimum_wallet_balance' => 'nullable|numeric|min:0|max:1000000',
            'message_service' => 'nullable|in:twilio,firebase,msg91',
            'otp_service_provider' => 'required_if:redirect_to,admin.settings.communication|in:twilio,firebase,msg91',
            'default_mobile_country_code' => 'nullable|string|max:8',
            'default_delivery_location' => 'nullable|string|max:255',
            'default_delivery_latitude' => 'nullable|numeric|between:-90,90',
            'default_delivery_longitude' => 'nullable|numeric|between:-180,180',
            'mail_driver' => 'nullable|in:smtp,log,array',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
            'mail_host' => 'nullable|string|max:255',
            'mail_port' => 'nullable|numeric',
            'mail_encryption' => 'nullable|in:,tls,ssl',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'message_template_order_confirmation' => 'nullable|string|max:1000',
            'message_template_delivery_update' => 'nullable|string|max:1000',
            'message_template_otp' => 'nullable|string|max:1000',
            'twilio_account_sid' => 'nullable|string|max:255',
            'twilio_auth_token' => 'nullable|string|max:255',
            'twilio_phone_number' => 'nullable|string|max:25',
            'twilio_call_enabled' => 'nullable|in:0,1',
            'msg91_authkey' => 'nullable|string|max:255',
            'msg91_otp_mode' => 'nullable|in:api,widget',
            'otp_length' => 'nullable|integer|between:4,8',
            'msg91_widget_id' => 'nullable|string|max:255',
            'msg91_widget_token' => 'nullable|string|max:255',
            'msg91_widget_id_web' => 'nullable|string|max:255',
            'msg91_widget_token_web' => 'nullable|string|max:255',
            'msg91_widget_id_app' => 'nullable|string|max:255',
            'msg91_widget_token_app' => 'nullable|string|max:255',
            'msg91_otp_template_id' => 'nullable|string|max:255',
            'msg91_order_confirmation_template_id' => 'nullable|string|max:255',
            'msg91_delivery_update_template_id' => 'nullable|string|max:255',
            'firebase_enabled' => 'nullable|in:0,1',
            'firebase_api_key' => 'nullable|string|max:255',
            'firebase_auth_domain' => 'nullable|string|max:255',
            'firebase_project_id' => 'nullable|string|max:255',
            'firebase_database_url' => 'nullable|string|max:255',
            'firebase_storage_bucket' => 'nullable|string|max:255',
            'firebase_messaging_sender_id' => 'nullable|string|max:255',
            'firebase_app_id' => 'nullable|string|max:255',
            'firebase_server_key' => 'nullable|string|max:255',
            'firebase_web_push_certificate_key' => 'nullable|string|max:512',
            'broadcast_connection' => 'nullable|in:null,log,pusher',
            'pusher_app_id' => 'nullable|string|max:255',
            'pusher_app_key' => 'nullable|string|max:255',
            'pusher_app_secret' => 'nullable|string|max:255',
            'pusher_app_cluster' => 'nullable|string|max:50',
            'pusher_host' => 'nullable|string|max:255',
            'pusher_port' => 'nullable|integer|min:1|max:65535',
            'pusher_scheme' => 'nullable|in:http,https',
            'social_login_enabled' => 'nullable|in:0,1',
            'social_login_google_enabled' => 'nullable|in:0,1',
            'social_login_apple_enabled' => 'nullable|in:0,1',
            'social_login_auto_register' => 'nullable|in:0,1',
            'social_login_auto_link_verified_email' => 'nullable|in:0,1',
            'social_login_google_web_client_id' => 'nullable|string|max:512',
            'social_login_apple_services_id' => 'nullable|string|max:255',
            // Stored in app_settings.value (TEXT, 65,535-byte ceiling in MySQL).
            // 60000 chars leaves headroom under that for real ToS/privacy-policy-
            // length HTML - the old 5000-char cap rejected genuinely-sized
            // legal documents outright. See F22 in project-review/FINDINGS.md.
            'legal_terms' => 'nullable|string|max:60000',
            'legal_privacy' => 'nullable|string|max:60000',
            'legal_refund' => 'nullable|string|max:60000',
            'legal_data_policy' => 'nullable|string|max:60000',
            'legal_account_deletion' => 'nullable|string|max:60000',
            'legal_contact_email' => 'nullable|email|max:255',
            'hero_title' => 'nullable|string|max:255',
            'hero_subtitle' => 'nullable|string|max:255',
            'hero_location_placeholder' => 'nullable|string|max:255',
            'hero_search_placeholder' => 'nullable|string|max:255',
            'hero_search_button_text' => 'nullable|string|max:255',
            'partner_nav_text' => 'nullable|string|max:255',
            'partner_modal_title' => 'nullable|string|max:255',
            'partner_modal_subtitle' => 'nullable|string|max:255',
            'partner_restaurant_title' => 'nullable|string|max:255',
            'partner_restaurant_text' => 'nullable|string|max:255',
            'partner_driver_title' => 'nullable|string|max:255',
            'partner_driver_text' => 'nullable|string|max:255',
            'footer_description' => 'nullable|string|max:255',
            'footer_company_title' => 'nullable|string|max:255',
            'footer_support_title' => 'nullable|string|max:255',
            'footer_legal_title' => 'nullable|string|max:255',
            'footer_link_about' => 'nullable|string|max:255',
            'footer_link_careers' => 'nullable|string|max:255',
            'footer_link_blog' => 'nullable|string|max:255',
            'footer_link_help' => 'nullable|string|max:255',
            'footer_link_contact' => 'nullable|string|max:255',
            'footer_link_faqs' => 'nullable|string|max:255',
            'footer_copyright' => 'nullable|string|max:255',
            'category_section_title' => 'nullable|string|max:255',
            'category_section_subtitle' => 'nullable|string|max:255',
            'collection_section_title' => 'nullable|string|max:255',
            'collection_section_subtitle' => 'nullable|string|max:255',
            'restaurants_section_title' => 'nullable|string|max:255',
            'restaurants_section_subtitle' => 'nullable|string|max:255',
            'assistant_enabled' => 'nullable|in:0,1',
            'assistant_name' => 'nullable|string|max:120',
            'assistant_cart_position_mode' => 'nullable|in:auto,header,bottom',
            'assistant_theme' => 'nullable|string|max:80',
            'assistant_voice_model' => ['nullable', 'string', 'max:160', 'regex:/live/i'],
            'assistant_text_model' => 'nullable|string|max:160',
            'assistant_wake_phrases' => 'nullable|string|max:500',
            'assistant_android_background_wake_enabled' => 'nullable|in:0,1',
            'assistant_gemini_api_key' => 'nullable|string|max:1024',
            'assistant_system_prompt' => 'nullable|string|max:8000',
            'assistant_rate_limit_per_user' => 'nullable|integer|min:1|max:500',
            'assistant_initial_free_minutes' => 'required_if:redirect_to,admin.settings.assistant|nullable|numeric|min:0|max:1440',
            'assistant_free_minutes_per_order' => 'required_if:redirect_to,admin.settings.assistant|nullable|numeric|min:0|max:1440',
            'assistant_gemini_session_limit_minutes' => 'required_if:redirect_to,admin.settings.assistant|nullable|numeric|min:0|max:120',
            'assistant_usage_reset_hours' => 'required_if:redirect_to,admin.settings.assistant|nullable|numeric|min:0|max:8760',
            'assistant_credit_expiry_days' => 'nullable|integer|min:1|max:3650',
            'assistant_charge_mode' => 'nullable|in:fixed,per_minute',
            'assistant_fixed_order_charge' => 'nullable|numeric|min:0|max:100000',
            'assistant_per_minute_charge' => 'nullable|numeric|min:0|max:100000',
            'assistant_takeaway_enabled' => 'nullable|in:0,1',
            'assistant_delivery_enabled' => 'nullable|in:0,1',
            'assistant_cart_enabled' => 'nullable|in:0,1',
            'assistant_reorder_enabled' => 'nullable|in:0,1',
            'assistant_log_retention_days' => 'nullable|integer|min:1|max:3650',
            'assistant_store_audio_opt_in_required' => 'nullable|in:0,1',
            'parcel_delivery_enabled' => 'nullable|in:0,1',
            'parcel_base_fare' => 'nullable|numeric|min:0|max:100000',
            'parcel_weight_rate_per_kg' => 'nullable|numeric|min:0|max:100000',
            'parcel_distance_rate_per_km' => 'nullable|numeric|min:0|max:100000',
            'parcel_standard_fee' => 'nullable|numeric|min:0|max:100000',
            'parcel_express_fee' => 'nullable|numeric|min:0|max:100000',
            'parcel_same_day_fee' => 'nullable|numeric|min:0|max:100000',
            'parcel_fragile_fee' => 'nullable|numeric|min:0|max:100000',
            'parcel_insurance_fee' => 'nullable|numeric|min:0|max:100000',
            'parcel_platform_fee' => 'nullable|numeric|min:0|max:100000',
            'parcel_tax_rate' => 'nullable|numeric|min:0|max:100',
            'parcel_max_weight_kg' => 'nullable|numeric|min:0.1|max:10000',
            'parcel_free_loading_minutes' => 'nullable|integer|min:0|max:180',
            'parcel_overtime_rate_per_minute' => 'nullable|numeric|min:0|max:1000',
            'app_language' => 'nullable|in:' . implode(',', array_keys(LanguageHelper::getSupportedLanguages())),
            'language_storage_mode' => 'nullable|in:cookie,session,database',
        ]);

        $redirectRoute = $request->input('redirect_to', 'admin.settings.index');
        $allowedRoutes = [
            'admin.settings.index',
            'admin.settings.homepage',
            'admin.settings.privacy',
            'admin.settings.driver_assignment',
            'admin.settings.communication',
            'admin.settings.notifications',
            'admin.settings.assistant',
            'admin.settings.parcel',
            'admin.settings.language',
            'admin.settings.map',
            'admin.settings.storage',
        ];

        if (! in_array($redirectRoute, $allowedRoutes)) {
            $redirectRoute = 'admin.settings.index';
        }

        if ($request->hasFile('firebase_service_account_json')) {
            $uploadedFile = $request->file('firebase_service_account_json');
            $contents = file_get_contents($uploadedFile->getRealPath());
            $serviceAccount = json_decode($contents, true);

            if (
                json_last_error() !== JSON_ERROR_NONE ||
                ! is_array($serviceAccount) ||
                empty($serviceAccount['project_id']) ||
                empty($serviceAccount['client_email']) ||
                empty($serviceAccount['private_key'])
            ) {
                return redirect()->route($redirectRoute)
                    ->withInput()
                    ->with('error', 'Firebase service account must be a valid Firebase Admin SDK JSON file.');
            }

            $path = 'firebase/service-account.json';

            if (! Storage::disk('local')->put($path, $contents)) {
                return redirect()->route($redirectRoute)
                    ->with('error', 'Firebase service account could not be saved. Please check storage permissions.');
            }

            if (! Storage::disk('local')->exists($path)) {
                return redirect()->route($redirectRoute)
                    ->with('error', 'Firebase service account could not be saved. Please check storage permissions.');
            }

            AppSetting::updateOrCreate([
                'key' => 'firebase_service_account_path'
            ], [
                'value' => $path,
                'type' => 'string',
            ]);
        }

        $settings = $request->except(['_token', 'firebase_service_account_json', 'redirect_to']);

        foreach (['google_maps_api_key', 'google_maps_key', 'twilio_account_sid', 'mail_password', 'twilio_auth_token', 'msg91_authkey', 'msg91_widget_token', 'msg91_widget_token_web', 'msg91_widget_token_app', 'firebase_api_key', 'firebase_project_id', 'firebase_database_url', 'firebase_storage_bucket', 'firebase_messaging_sender_id', 'firebase_app_id', 'firebase_server_key', 'pusher_app_secret', 'media_s3_secret', 'assistant_gemini_api_key'] as $sensitiveField) {
            if (
                array_key_exists($sensitiveField, $settings)
                && ($settings[$sensitiveField] === '' || $this->looksMaskedSettingValue((string) $settings[$sensitiveField]))
            ) {
                unset($settings[$sensitiveField]);
            }
        }

        if ($redirectRoute === 'admin.settings.driver_assignment') {
            $settings['ride_auto_assignment_enabled'] = $request->boolean('ride_auto_assignment_enabled') ? '1' : '0';
        }

        if (array_key_exists('currency_decimals', $settings)) {
            $settings['currency_decimals'] = max(2, min(5, (int) $settings['currency_decimals']));
        }

        foreach ($settings as $key => $value) {
            AppSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $this->normalizeSettingValue($value),
                    'type' => $this->detectType($value),
                ]
            );
        }

        if (($settings['media_storage_driver'] ?? null) === 'local') {
            try {
                MediaStorage::ensureLocalStorageReady();
            } catch (\Throwable $exception) {
                return redirect()->route($redirectRoute)
                    ->withInput()
                    ->with('error', 'Local media storage could not be prepared: ' . $exception->getMessage());
            }
        }

        // Clear cache
        Cache::forget('app_settings');
        AppSetting::forgetMemo();

        return redirect()->route($redirectRoute)
            ->with('success', 'Settings updated successfully!');
    }

    private function legalDocumentDefinitions(): array
    {
        return [
            'terms' => [
                'key' => 'legal_terms',
                'title' => 'Terms of Service',
                'description' => 'Account, order, payment, cancellation, and support terms shown to users.',
                'placeholder' => "<h2>Terms of Service</h2>\n<p>Write the platform terms that customers, sellers, and delivery partners must follow.</p>",
            ],
            'privacy' => [
                'key' => 'legal_privacy',
                'title' => 'Privacy Policy',
                'description' => 'How customer, seller, driver, order, and location data is collected and used.',
                'placeholder' => "<h2>Privacy Policy</h2>\n<p>Describe what data is collected, why it is processed, and how users can contact support.</p>",
            ],
            'refund' => [
                'key' => 'legal_refund',
                'title' => 'Refund Policy',
                'description' => 'Refund eligibility, payment reversal timelines, and support review conditions.',
                'placeholder' => "<h2>Refund Policy</h2>\n<p>Explain when refunds are approved and how long payment reversals may take.</p>",
            ],
            'data-policy' => [
                'key' => 'legal_data_policy',
                'title' => 'Data Policy',
                'description' => 'Storage, export, retention, protection, and processing details for user data.',
                'placeholder' => "<h2>Data Policy</h2>\n<p>Explain data storage, retention, export, and protection practices.</p>",
            ],
            'account-deletion' => [
                'key' => 'legal_account_deletion',
                'title' => 'Account Deletion Policy',
                'description' => 'How users request deletion and when deletion can be delayed for open obligations.',
                'placeholder' => "<h2>Account Deletion Policy</h2>\n<p>Explain how users can request account deletion and what records may be retained.</p>",
            ],
        ];
    }

    private function legalDocuments(array $settings)
    {
        return collect($this->legalDocumentDefinitions())->map(function (array $definition, string $slug) use ($settings) {
            return array_merge($definition, [
                'slug' => $slug,
                'content' => $settings[$definition['key']] ?? '',
                'has_content' => filled($settings[$definition['key']] ?? ''),
            ]);
        });
    }

    private function legalDocument(string $slug, array $settings): array
    {
        $document = $this->legalDocuments($settings)->get($slug);

        abort_if(! $document, 404);

        return $document;
    }
    private function detectType($value)
    {
        if (is_array($value)) return 'json';
        if (is_bool($value)) return 'boolean';
        if (is_numeric($value)) return 'number';
        return 'string';
    }

    private function normalizeSettingValue($value)
    {
        return $value === null ? '' : $value;
    }

    private function looksMaskedSettingValue(string $value): bool
    {
        return preg_match('/^[^*]*\*{4,}[^*]*$/', $value) === 1;
    }

    public function updateAppBranding(Request $request)
    {
        $request->validate([
            'app_name' => 'required|string|max:255',
            'app_logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
            'app_icon' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:512',
            'app_favicon' => 'nullable|file|mimes:ico,png,jpg,jpeg,webp,svg|max:512',
            'frontend_background_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:4096',
            'remove_app_logo' => 'nullable|boolean',
            'remove_app_icon' => 'nullable|boolean',
            'remove_app_favicon' => 'nullable|boolean',
            'remove_frontend_background_image' => 'nullable|boolean',
            'header_branding_type' => 'nullable|in:text,logo,logo_text',
            'customer_grocery_home_version' => 'nullable|in:v1,v2,v3',
            'customer_food_home_version' => 'nullable|in:v1,v3',
            'primary_color' => 'nullable|string|max:7',
            'web_header_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => 'nullable|string|max:7',
            'restaurant_primary_color' => 'nullable|string|max:7',
            'restaurant_secondary_color' => 'nullable|string|max:7',
            'driver_primary_color' => 'nullable|string|max:7',
            'driver_secondary_color' => 'nullable|string|max:7',
            'customer_play_store_url' => 'nullable|url|max:500',
            'customer_app_store_url' => 'nullable|url|max:500',
            'customer_deeplink_scheme' => 'nullable|string|max:80',
            'customer_deeplink_base_url' => 'nullable|url|max:500',
            'customer_order_deeplink_template' => 'nullable|string|max:500',
            'customer_restaurant_deeplink_template' => 'nullable|string|max:500',
            'customer_wallet_deeplink_template' => 'nullable|string|max:500',
            'onboarding_intro_title' => 'nullable|string|max:255',
            'onboarding_intro_subtitle' => 'nullable|string|max:500',
            'onboarding_slide_1_title' => 'nullable|string|max:255',
            'onboarding_slide_1_description' => 'nullable|string|max:500',
            'onboarding_slide_1_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'remove_onboarding_slide_1_image' => 'nullable|boolean',
            'onboarding_slide_2_title' => 'nullable|string|max:255',
            'onboarding_slide_2_description' => 'nullable|string|max:500',
            'onboarding_slide_2_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'remove_onboarding_slide_2_image' => 'nullable|boolean',
            'onboarding_slide_3_title' => 'nullable|string|max:255',
            'onboarding_slide_3_description' => 'nullable|string|max:500',
            'onboarding_slide_3_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'remove_onboarding_slide_3_image' => 'nullable|boolean',
        ]);

        foreach ($this->brandingImageFields() as $field) {
            if ($request->boolean("remove_{$field}")) {
                $this->removeBrandingUpload($field);
            }
        }

        try {
            foreach ($this->brandingImageFields() as $field) {
                $this->storeBrandingUpload($request, $field);
            }
        } catch (\Throwable $exception) {
            return redirect()->route('admin.settings.branding')
                ->withInput()
                ->with('error', 'Branding image could not be saved: ' . $exception->getMessage());
        }

        AppSetting::updateOrCreate(['key' => 'app_name'], ['value' => $request->app_name, 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'header_branding_type'], ['value' => $request->header_branding_type ?? 'text', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_grocery_home_version'], ['value' => $request->customer_grocery_home_version ?? 'v1', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_food_home_version'], ['value' => $request->customer_food_home_version ?? 'v3', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'primary_color'], ['value' => $request->primary_color ?? '#6366f1', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'web_header_color'], ['value' => $request->web_header_color ?? '#ffffff', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'secondary_color'], ['value' => $request->secondary_color ?? '#8b5cf6', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'restaurant_primary_color'], ['value' => $request->restaurant_primary_color ?? ($request->primary_color ?? '#0A9443'), 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'restaurant_secondary_color'], ['value' => $request->restaurant_secondary_color ?? ($request->secondary_color ?? '#0C7038'), 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'driver_primary_color'], ['value' => $request->driver_primary_color ?? ($request->primary_color ?? '#0A9443'), 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'driver_secondary_color'], ['value' => $request->driver_secondary_color ?? ($request->secondary_color ?? '#0C7038'), 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_play_store_url'], ['value' => $request->customer_play_store_url ?? '', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_app_store_url'], ['value' => $request->customer_app_store_url ?? '', 'type' => 'string']);
        $appName = AppSetting::getValue('app_name', config('app.name', 'App'));
        $defaultDeepLinkScheme = Str::slug((string) $appName, '') ?: 'app';

        AppSetting::updateOrCreate(['key' => 'customer_deeplink_scheme'], ['value' => $request->customer_deeplink_scheme ?? $defaultDeepLinkScheme, 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_deeplink_base_url'], ['value' => $request->customer_deeplink_base_url ?? '', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_order_deeplink_template'], ['value' => $request->customer_order_deeplink_template ?? $defaultDeepLinkScheme.'://orders/{order_id}', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_restaurant_deeplink_template'], ['value' => $request->customer_restaurant_deeplink_template ?? $defaultDeepLinkScheme.'://restaurants/{restaurant_id}', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'customer_wallet_deeplink_template'], ['value' => $request->customer_wallet_deeplink_template ?? $defaultDeepLinkScheme.'://wallet', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'onboarding_intro_title'], ['value' => $request->onboarding_intro_title ?? '', 'type' => 'string']);
        AppSetting::updateOrCreate(['key' => 'onboarding_intro_subtitle'], ['value' => $request->onboarding_intro_subtitle ?? '', 'type' => 'string']);

        foreach ([1, 2, 3] as $index) {
            AppSetting::updateOrCreate(
                ['key' => "onboarding_slide_{$index}_title"],
                ['value' => $request->input("onboarding_slide_{$index}_title", ''), 'type' => 'string']
            );
            AppSetting::updateOrCreate(
                ['key' => "onboarding_slide_{$index}_description"],
                ['value' => $request->input("onboarding_slide_{$index}_description", ''), 'type' => 'string']
            );

        }

        Cache::forget('app_settings');
        AppSetting::forgetMemo();

        return redirect()->route('admin.settings.branding')
            ->with('success', 'App branding updated successfully!');
    }

    private function brandingImageFields(): array
    {
        return [
            'app_logo',
            'app_icon',
            'app_favicon',
            'frontend_background_image',
            'onboarding_slide_1_image',
            'onboarding_slide_2_image',
            'onboarding_slide_3_image',
        ];
    }

    private function storeBrandingUpload(Request $request, string $field): void
    {
        if (! $request->hasFile($field)) {
            return;
        }

        $file = $request->file($field);

        if (! $file || ! $file->isValid()) {
            throw new \RuntimeException("The {$field} upload is not valid.");
        }

        $existingPath = AppSetting::getValue($field);
        $newPath = MediaStorage::store($file, 'branding');

        AppSetting::updateOrCreate(
            ['key' => $field],
            ['value' => $newPath, 'type' => 'string']
        );

        if ($existingPath && $existingPath !== $newPath) {
            MediaStorage::delete($existingPath);
        }
    }

    private function removeBrandingUpload(string $field): void
    {
        $existingPath = AppSetting::getValue($field);

        MediaStorage::delete($existingPath);

        AppSetting::updateOrCreate(
            ['key' => $field],
            ['value' => '', 'type' => 'string']
        );
    }

    public function updatePaymentSettings(Request $request)
    {
        $request->validate([
            'payment_gateway_enabled' => 'nullable|in:0,1',
            'cod_enabled' => 'nullable|in:0,1',
            'payment_gateway_provider' => 'nullable|in:' . implode(',', array_keys(GatewayRegistry::paymentProviders())),
            'enabled_payment_gateways' => 'nullable|array',
            'enabled_payment_gateways.*' => 'nullable|in:' . implode(',', array_keys(GatewayRegistry::customerSelectablePaymentProviders())),
            'payout_gateway_provider' => 'nullable|in:' . implode(',', array_keys(GatewayRegistry::payoutProviders())),
            'auto_payout_enabled' => 'nullable|in:0,1',
            'payment_gateway_logo' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:2048',
            'payment_gateway_logo_razorpay' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:2048',
            'payment_gateway_logo_stripe' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:2048',
            'payment_gateway_logo_cashfree' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:2048',
            'country_code' => 'nullable|string|max:16',
            'currency_code' => 'nullable|string|max:8',
            'currency_symbol' => 'nullable|string|max:8',
            'currency_decimals' => 'nullable|integer|min:2|max:5',
            'customer_deeplink_base_url' => 'nullable|string|max:2048',
            'razorpay_key' => 'nullable|string',
            'razorpay_secret' => 'nullable|string',
            'razorpay_mode' => 'nullable|in:test,live',
            'razorpay_x_account_number' => 'nullable|string',
            'stripe_key' => 'nullable|string',
            'stripe_secret' => 'nullable|string',
            'stripe_mode' => 'nullable|in:test,live',
            'stripe_webhook_secret' => 'nullable|string',
            'cashfree_key' => 'nullable|string',
            'cashfree_secret' => 'nullable|string',
            'cashfree_mode' => 'nullable|in:test,live',
            'paystack_public_key' => 'nullable|string',
            'paystack_secret_key' => 'nullable|string',
            'paystack_mode' => 'nullable|in:test,live',
            'sslcommerz_store_id' => 'nullable|string',
            'sslcommerz_store_password' => 'nullable|string',
            'sslcommerz_mode' => 'nullable|in:test,live',
            'mollie_key' => 'nullable|string',
            'mollie_profile_id' => 'nullable|string',
            'mollie_mode' => 'nullable|in:test,live',
            'mollie_oauth_client_id' => 'nullable|string',
            'mollie_oauth_client_secret' => 'nullable|string',
            'senangpay_merchant_id' => 'nullable|string',
            'senangpay_secret_key' => 'nullable|string',
            'senangpay_mode' => 'nullable|in:test,live',
            'bkash_app_key' => 'nullable|string',
            'bkash_app_secret' => 'nullable|string',
            'bkash_username' => 'nullable|string',
            'bkash_password' => 'nullable|string',
            'bkash_mode' => 'nullable|in:test,live',
            'mercadopago_public_key' => 'nullable|string',
            'mercadopago_access_token' => 'nullable|string',
            'mercadopago_mode' => 'nullable|in:test,live',
            'mercadopago_oauth_client_id' => 'nullable|string',
            'mercadopago_oauth_client_secret' => 'nullable|string',
            'skrill_merchant_email' => 'nullable|string',
            'skrill_secret_word' => 'nullable|string',
            'skrill_mode' => 'nullable|in:test,live',
            'easypaisa_store_id' => 'nullable|string',
            'easypaisa_hash_key' => 'nullable|string',
            'easypaisa_mode' => 'nullable|in:test,live',
        ]);

        $settings = $request->only([
            'payment_gateway_enabled',
            'cod_enabled',
            'payment_gateway_provider',
            'payout_gateway_provider',
            'auto_payout_enabled',
            'country_code',
            'currency_code',
            'currency_symbol',
            'currency_decimals',
            'customer_deeplink_base_url',
            'razorpay_key',
            'razorpay_secret',
            'razorpay_mode',
            'razorpay_x_account_number',
            'stripe_key',
            'stripe_secret',
            'stripe_mode',
            'stripe_webhook_secret',
            'cashfree_key',
            'cashfree_secret',
            'cashfree_mode',
            'paystack_public_key',
            'paystack_secret_key',
            'paystack_mode',
            'sslcommerz_store_id',
            'sslcommerz_store_password',
            'sslcommerz_mode',
            'mollie_key',
            'mollie_profile_id',
            'mollie_mode',
            'mollie_oauth_client_id',
            'mollie_oauth_client_secret',
            'senangpay_merchant_id',
            'senangpay_secret_key',
            'senangpay_mode',
            'bkash_app_key',
            'bkash_app_secret',
            'bkash_username',
            'bkash_password',
            'bkash_mode',
            'mercadopago_public_key',
            'mercadopago_access_token',
            'mercadopago_mode',
            'mercadopago_oauth_client_id',
            'mercadopago_oauth_client_secret',
            'skrill_merchant_email',
            'skrill_secret_word',
            'skrill_mode',
            'easypaisa_store_id',
            'easypaisa_hash_key',
            'easypaisa_mode',
        ]);

        $customerGatewayProviders = GatewayRegistry::customerSelectablePaymentProviders();
        $enabledGateways = array_values(array_filter(
            array_map(fn ($gateway) => strtolower((string) $gateway), $request->input('enabled_payment_gateways', [])),
            fn ($gateway) => array_key_exists($gateway, $customerGatewayProviders)
        ));

        $paymentGatewayEnabled = filter_var($settings['payment_gateway_enabled'] ?? '1', FILTER_VALIDATE_BOOLEAN);
        $activeCustomerGateway = strtolower((string) ($settings['payment_gateway_provider'] ?? 'razorpay'));

        if ($paymentGatewayEnabled && array_key_exists($activeCustomerGateway, $customerGatewayProviders)) {
            $enabledGateways[] = $activeCustomerGateway;
            $enabledGateways = array_values(array_unique($enabledGateways));
        }

        if ($paymentGatewayEnabled && empty($enabledGateways)) {
            return redirect()->route('admin.settings.payment')
                ->withInput()
                ->withErrors(['payment_gateway_provider' => 'Select a supported payment provider, or disable online payments.']);
        }

        if (! array_key_exists($activeCustomerGateway, $customerGatewayProviders) && ! empty($enabledGateways)) {
            $settings['payment_gateway_provider'] = $enabledGateways[0];
        }

        $settings['enabled_payment_gateways'] = json_encode($enabledGateways);if (array_key_exists('currency_decimals', $settings)) {
            $settings['currency_decimals'] = max(2, min(5, (int) $settings['currency_decimals']));
        }

        foreach ([
            'razorpay_secret',
            'stripe_secret',
            'stripe_webhook_secret',
            'cashfree_secret',
            'paystack_secret_key',
            'sslcommerz_store_password',
            'mollie_key',
            'mollie_oauth_client_secret',
            'senangpay_secret_key',
            'bkash_app_secret',
            'bkash_password',
            'mercadopago_access_token',
            'mercadopago_oauth_client_secret',
            'skrill_secret_word',
            'easypaisa_hash_key',
        ] as $sensitiveField) {
            if (array_key_exists($sensitiveField, $settings) && $settings[$sensitiveField] === '') {
                unset($settings[$sensitiveField]);
            }
        }

        if ($request->hasFile('payment_gateway_logo')) {
            $existingLogo = AppSetting::getValue('payment_gateway_logo');
            MediaStorage::delete($existingLogo);

            $logoPath = $request->file('payment_gateway_logo')->store('branding/payment-gateways', 'public');
            AppSetting::updateOrCreate(
                ['key' => 'payment_gateway_logo'],
                ['value' => $logoPath, 'type' => 'string']
            );
        }

        foreach (array_keys(GatewayRegistry::customerSelectablePaymentProviders()) as $gateway) {
            $field = 'payment_gateway_logo_' . $gateway;
            if (!$request->hasFile($field)) {
                continue;
            }

            $settingKey = 'payment_gateway_logo_' . $gateway;
            $existingLogo = AppSetting::getValue($settingKey);
            MediaStorage::delete($existingLogo);

            $logoPath = $request->file($field)->store('branding/payment-gateways', 'public');
            AppSetting::updateOrCreate(
                ['key' => $settingKey],
                ['value' => $logoPath, 'type' => 'string']
            );
        }

        foreach ($settings as $key => $value) {
            AppSetting::updateOrCreate([
                'key' => $key
            ], [
                'value' => $this->normalizeSettingValue($value),
                'type' => 'string'
            ]);
        }

        Cache::forget('app_settings');

        return redirect()->route('admin.settings.index')
            ->with('success', 'Payment settings updated successfully!');
    }

    private function schedulerCronCommand(): string
    {
        $php = escapeshellarg($this->phpCliPath());
        $projectPath = escapeshellarg(base_path());

        return "* * * * * cd {$projectPath} && {$php} artisan schedule:run >> /dev/null 2>&1";
    }

    private function windowsSchedulerCommand(): string
    {
        return 'schtasks /Create /TN "Swaad Laravel Scheduler" /TR "'
            . $this->windowsTaskRunCommand()
            . '" /SC MINUTE /MO 1 /F';
    }

    private function windowsTaskRunCommand(): string
    {
        return '"' . $this->phpCliPath() . '" "' . base_path('artisan') . '" schedule:run';
    }

    private function phpCliPath(): string
    {
        $binary = PHP_BINDIR . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');

        return @is_file($binary) ? $binary : (PHP_OS_FAMILY === 'Windows' ? PHP_BINARY : '/usr/bin/php');
    }

    private function scheduledTasks(): array
    {
        $path = base_path('routes/console.php');
        if (!File::exists($path)) {
            return [];
        }

        $lines = preg_split('/\R/', File::get($path));
        $tasks = [];
        $comment = null;

        foreach ($lines as $index => $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, '//')) {
                $comment = trim(substr($trimmed, 2));
                continue;
            }

            if (!str_contains($trimmed, 'Schedule::')) {
                continue;
            }

            $statement = $trimmed;
            if (!str_ends_with($trimmed, ';')) {
                for ($next = $index + 1; $next < count($lines); $next++) {
                    $statement .= ' ' . trim($lines[$next]);
                    if (str_ends_with(trim($lines[$next]), ';')) {
                        break;
                    }
                }
            }

            preg_match_all('/->([a-zA-Z0-9_]+)\((.*?)\)/', $statement, $methodMatches, PREG_SET_ORDER);
            preg_match("/Schedule::command\\('([^']+)'\\)/", $statement, $commandMatch);
            $frequencyMatch = end($methodMatches) ?: [];

            $tasks[] = [
                'name' => $comment ?: ($commandMatch[1] ?? 'Scheduled callback'),
                'type' => str_contains($statement, 'Schedule::command') ? 'Command' : 'Callback',
                'command' => $commandMatch[1] ?? 'Closure / service callback',
                'frequency' => $frequencyMatch[1] ?? 'custom',
                'expression' => $frequencyMatch[2] ?? '',
            ];

            $comment = null;
        }

        return $tasks;
    }
}
