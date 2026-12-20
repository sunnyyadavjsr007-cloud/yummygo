<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\GatewayConnectedAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GatewayConnectController extends Controller
{
    private const SUPPORTED_PROVIDERS = ['mollie', 'mercadopago'];

    public function connect(Request $request, string $provider)
    {
        $provider = strtolower($provider);
        abort_unless(in_array($provider, self::SUPPORTED_PROVIDERS, true), 404);

        $state = Str::random(40);
        session(["gateway_connect_state_{$provider}" => $state]);

        $redirectUri = route('gateway-connect.callback', ['provider' => $provider]);

        $url = match ($provider) {
            'mollie' => 'https://my.mollie.com/oauth2/authorize?' . http_build_query([
                'client_id' => $this->clientId($provider),
                'state' => $state,
                'scope' => 'organizations.read payments.read payments.write',
                'response_type' => 'code',
                'approval_prompt' => 'auto',
                'redirect_uri' => $redirectUri,
            ]),
            'mercadopago' => 'https://auth.mercadopago.com/authorization?' . http_build_query([
                'client_id' => $this->clientId($provider),
                'response_type' => 'code',
                'platform_id' => 'mp',
                'state' => $state,
                'redirect_uri' => $redirectUri,
            ]),
        };

        return redirect()->away($url);
    }

    public function callback(Request $request, string $provider)
    {
        $provider = strtolower($provider);
        abort_unless(in_array($provider, self::SUPPORTED_PROVIDERS, true), 404);

        $expectedState = session("gateway_connect_state_{$provider}");
        session()->forget("gateway_connect_state_{$provider}");

        if (! $expectedState || $request->query('state') !== $expectedState) {
            return $this->redirectBack($provider, false, 'Connection request could not be verified. Please try again.');
        }

        $code = $request->query('code');
        if (! $code) {
            return $this->redirectBack($provider, false, $request->query('error_description', 'Authorization was cancelled or denied.'));
        }

        try {
            $token = $this->exchangeCodeForToken($provider, $code, route('gateway-connect.callback', ['provider' => $provider]));
        } catch (\Throwable $e) {
            return $this->redirectBack($provider, false, 'Unable to connect: ' . $e->getMessage());
        }

        GatewayConnectedAccount::updateOrCreate(
            ['user_id' => Auth::id(), 'provider' => $provider],
            [
                'access_token_encrypted' => $token['access_token'],
                'refresh_token_encrypted' => $token['refresh_token'] ?? null,
                'external_account_id' => $token['external_account_id'] ?? null,
                'status' => 'connected',
                'expires_at' => isset($token['expires_in']) ? now()->addSeconds((int) $token['expires_in']) : null,
                'meta' => $token['meta'] ?? null,
            ]
        );

        return $this->redirectBack($provider, true, ucfirst($provider) . ' account connected successfully.');
    }

    public function disconnect(Request $request, string $provider)
    {
        $provider = strtolower($provider);
        abort_unless(in_array($provider, self::SUPPORTED_PROVIDERS, true), 404);

        GatewayConnectedAccount::where('user_id', Auth::id())
            ->where('provider', $provider)
            ->delete();

        return $this->redirectBack($provider, true, ucfirst($provider) . ' account disconnected.');
    }

    private function exchangeCodeForToken(string $provider, string $code, string $redirectUri): array
    {
        if ($provider === 'mollie') {
            $response = Http::asForm()
                ->withBasicAuth($this->clientId('mollie'), $this->clientSecret('mollie'))
                ->post('https://api.mollie.com/oauth2/tokens', [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => $redirectUri,
                ]);

            if ($response->failed()) {
                throw new \RuntimeException($response->json('error_description', 'Mollie token exchange failed.'));
            }

            $payload = $response->json();

            // Fetch the connected organization ID so checkout-time split payments know which
            // Mollie profile to route funds to.
            $organizationId = null;
            $orgResponse = Http::withToken($payload['access_token'])->get('https://api.mollie.com/v2/organizations/me');
            if ($orgResponse->successful()) {
                $organizationId = $orgResponse->json('id');
            }

            return [
                'access_token' => $payload['access_token'],
                'refresh_token' => $payload['refresh_token'] ?? null,
                'expires_in' => $payload['expires_in'] ?? null,
                'external_account_id' => $organizationId,
            ];
        }

        if ($provider === 'mercadopago') {
            $response = Http::asForm()->post('https://api.mercadopago.com/oauth/token', [
                'client_id' => $this->clientId('mercadopago'),
                'client_secret' => $this->clientSecret('mercadopago'),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ]);

            if ($response->failed()) {
                throw new \RuntimeException($response->json('message', 'Mercado Pago token exchange failed.'));
            }

            $payload = $response->json();

            return [
                'access_token' => $payload['access_token'],
                'refresh_token' => $payload['refresh_token'] ?? null,
                'expires_in' => $payload['expires_in'] ?? null,
                'external_account_id' => isset($payload['user_id']) ? (string) $payload['user_id'] : null,
                'meta' => ['public_key' => $payload['public_key'] ?? null],
            ];
        }

        throw new \RuntimeException('Unsupported provider.');
    }

    private function redirectBack(string $provider, bool $success, string $message)
    {
        $user = Auth::user();
        $fallback = $user && method_exists($user, 'hasRole') && $user->hasRole(['restaurant_owner', 'restaurant_staff'])
            ? route('restaurant.settings.index')
            : route('home');

        return redirect($fallback)->with($success ? 'success' : 'error', $message);
    }

    private function clientId(string $provider): string
    {
        $value = AppSetting::getValue($provider . '_oauth_client_id');
        if (! $value) {
            throw new \RuntimeException(ucfirst($provider) . ' Connect is not configured by the admin yet.');
        }

        return (string) $value;
    }

    private function clientSecret(string $provider): string
    {
        $value = AppSetting::getValue($provider . '_oauth_client_secret');
        if (! $value) {
            throw new \RuntimeException(ucfirst($provider) . ' Connect is not configured by the admin yet.');
        }

        return (string) $value;
    }
}
