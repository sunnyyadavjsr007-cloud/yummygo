<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicBrandingContentTest extends TestCase
{
    public function test_guests_receive_configured_content_and_currency_without_private_settings(): void
    {
        config(['cache.default' => 'array']);
        Cache::put('app_settings', [
            'app_name' => 'Market API',
            'site_description' => 'Configured site description',
            'footer_description' => 'Configured footer',
            'about_us' => 'Configured about content',
            'currency_code' => 'usd',
            'currency_symbol' => '$',
            'currency_decimals' => '3',
            'stripe_secret' => 'private-test-value',
        ]);

        $response = $this->getJson('/api/app/branding');

        $response->assertOk()
            ->assertJsonPath('data.app_name', 'Market API')
            ->assertJsonPath('data.site_description', 'Configured site description')
            ->assertJsonPath('data.footer_description', 'Configured footer')
            ->assertJsonPath('data.about_us', 'Configured about content')
            ->assertJsonPath('data.currency_code', 'USD')
            ->assertJsonPath('data.currency_symbol', '$')
            ->assertJsonPath('data.currency_decimals', 3)
            ->assertJsonMissingPath('data.stripe_secret');
    }

    public function test_about_content_can_use_site_description_and_currency_precision_is_bounded(): void
    {
        config(['cache.default' => 'array']);
        Cache::put('app_settings', [
            'app_name' => 'Market API',
            'site_description' => 'About from site settings',
            'currency_decimals' => '9',
        ]);

        $this->getJson('/api/app/branding')->assertOk()
            ->assertJsonPath('data.about_us', 'About from site settings')
            ->assertJsonPath('data.currency_decimals', 5);
    }
}
