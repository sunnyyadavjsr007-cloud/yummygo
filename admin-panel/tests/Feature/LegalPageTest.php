<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SettingController;
use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class LegalPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_page_renders_html_content(): void
    {
        $view = view('legal', [
            'settings' => ['legal_privacy' => '<strong>Privacy content</strong>'],
            'type' => 'privacy',
        ])->render();

        $this->assertStringContainsString('<strong>Privacy content</strong>', $view);
        $this->assertStringNotContainsString('&lt;strong&gt;Privacy content&lt;/strong&gt;', $view);
    }

    public function test_long_html_privacy_content_can_be_saved(): void
    {
        $controller = app(SettingController::class);
        $html = str_repeat('<p>Privacy paragraph with rich formatting.</p>', 300);

        $request = Request::create('/admin/settings', 'POST', [
            'redirect_to' => 'admin.settings.privacy',
            'legal_privacy' => $html,
        ]);

        $response = $controller->update($request);

        $this->assertTrue($response->isRedirect());
        $this->assertSame($html, AppSetting::getValue('legal_privacy'));
    }
}
