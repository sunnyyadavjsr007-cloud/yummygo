<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A fresh copy of the product cannot be installed without a purchase code the licence server accepts. */
class InstallLicenseGateTest extends TestCase
{
    private string $lock;
    private ?string $savedLock = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lock = storage_path('app/installed.lock');
        File::ensureDirectoryExists(dirname($this->lock));
        if (File::exists($this->lock)) {
            $this->savedLock = File::get($this->lock);
            File::delete($this->lock);
        }
    }

    protected function tearDown(): void
    {
        if ($this->savedLock !== null) {
            File::put($this->lock, $this->savedLock);
        } else {
            File::delete($this->lock);
        }
        parent::tearDown();
    }

    public function test_the_database_and_install_steps_cannot_be_reached_without_a_verified_code(): void
    {
        $this->get('/install?step=2')->assertRedirect(route('install.show', ['step' => 1]));
        $this->get('/install?step=3')->assertRedirect(route('install.show', ['step' => 1]));

        $this->post('/install/database', ['db_host' => '127.0.0.1', 'db_port' => 3306, 'db_name' => 'x', 'db_user' => 'u', 'db_pass' => '', 'app_url' => 'https://example.com'])
            ->assertRedirect(route('install.show', ['step' => 1]))->assertSessionHasErrors('activation_code');
    }

    public function test_a_code_the_licence_server_refuses_does_not_unlock_the_installer(): void
    {
        Http::fake(['support.renjotech.in/*' => Http::response(['success' => false, 'message' => 'Invalid purchase code'], 200)]);

        $this->post('/install/license', ['activation_code' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'])->assertSessionHasErrors('activation_code');
        $this->assertFalse((bool) session('installer.license_verified'));
        $this->get('/install?step=2')->assertRedirect(route('install.show', ['step' => 1]));
    }

    public function test_an_unreachable_licence_server_fails_closed(): void
    {
        Http::fake(['support.renjotech.in/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);

        $this->post('/install/license', ['activation_code' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'])->assertSessionHasErrors('activation_code');
        $this->assertFalse((bool) session('installer.license_verified'));
    }

    public function test_an_accepted_code_opens_the_next_step_and_is_remembered_for_the_install(): void
    {
        Http::fake(['support.renjotech.in/*' => Http::response(['success' => true, 'buyer' => 'A Buyer', 'message' => 'Verified'], 200)]);

        $this->post('/install/license', ['activation_code' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'])->assertRedirect(route('install.show', ['step' => 2]));
        $this->assertTrue((bool) session('installer.license_verified'));
        $this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', session('installer.purchase_code'));
    }

    public function test_an_installed_copy_refuses_the_installer_altogether(): void
    {
        File::put($this->lock, 'installed');

        $this->get('/install?step=1')->assertRedirect(route('login'));
        $this->post('/install/license', ['activation_code' => 'x'])->assertForbidden();
    }
}
