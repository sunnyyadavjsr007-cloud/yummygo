<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AppSetting;
use App\Models\Restaurant;
use App\Models\PartnerApplication;
use App\Models\DeliveryArea;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerController extends Controller
{
    /**
     * Show partner registration page
     */
    public function showRegistrationForm(Request $request)
    {
        $services = \App\Models\Service::query()
            ->whereIn('slug', ['grocery', 'food'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'tagline', 'header_color']);
        $ride = \App\Models\Service::isEnabled('parcel');
        $startType = in_array($request->query('type'), ['restaurant', 'driver'], true) ? $request->query('type') : null;

        return view('partner.register', compact('services', 'ride', 'startType'));
    }

    /**
     * Submit a partner application. It goes through exactly the same checks and storage as the mobile apps
     * (service-aware vehicles and documents, delivery zone from the pinned location), so the admin reviews one
     * kind of application whichever way it arrived.
     */
    public function submitRegistration(Request $request, \App\Http\Controllers\Api\PartnerApplicationController $api)
    {
        foreach (['business_phone', 'contact_phone'] as $phoneField) {
            if ($request->filled($phoneField)) {
                $request->merge([$phoneField => $this->normalizeRegistrationPhone((string) $request->input($phoneField))]);
            }
        }

        $response = $api->submit($request, true);

        if ($response->getStatusCode() === 201) {
            $number = data_get($response->getData(true), 'data.application_number');
            if ($application = PartnerApplication::where('application_number', $number)->first()) {
                $this->sendApplicationEmails($application);
            }
        }

        return $response;
    }

    private function normalizeRegistrationPhone(string $phone): string
    {
        $phone = trim($phone);
        $hasPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/\D+/', '', $phone) ?: '';

        return $hasPlus ? '+'.$digits : $digits;
    }

    /**
     * Send email notifications
     */
    private function sendApplicationEmails($application)
    {
        try {
            $appName = AppSetting::getValue('app_name', config('app.name', 'App'));
            $adminEmail = config('mail.admin_email', config('mail.from.address'));
            
            // Admin notification
            Mail::send('emails.partner-application', ['application' => $application], function ($mail) use ($adminEmail, $application) {
                $mail->to($adminEmail)
                    ->subject('New Partner Application - ' . $application->application_number);
            });

            // Applicant confirmation
            $applicantEmail = $application->partner_type === 'restaurant' ? $application->contact_email : $application->email;
            Mail::send('emails.partner-confirmation', ['application' => $application], function ($mail) use ($applicantEmail, $appName) {
                $mail->to($applicantEmail)
                    ->subject('Application Received - '.$appName.' Partner Program');
            });
        } catch (\Exception $e) {
            \Log::error('Failed to send application email: ' . $e->getMessage());
        }
    }

    /**
     * Get application status
     */
    public function getApplicationStatus($applicationNumber)
    {
        $application = PartnerApplication::where('application_number', $applicationNumber)->firstOrFail();
        
        return response()->json([
            'success' => true,
            'status' => $application->status,
            'message' => $this->getStatusMessage($application->status),
            'application' => $application
        ]);
    }

    private function getStatusMessage($status)
    {
        switch ($status) {
            case 'pending':
                return 'Your application is under review. We will get back to you within 2-3 business days.';
            case 'approved':
                return 'Congratulations! Your application has been approved. You can now login to your dashboard.';
            case 'rejected':
                return 'We regret to inform you that your application has been declined. Please contact support for more details.';
            default:
                return 'Status unknown';
        }
    }
}
