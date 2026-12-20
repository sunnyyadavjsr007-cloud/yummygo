<?php

namespace Tests\Feature;

use App\Http\Controllers\InstallController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use Tests\TestCase;

class InstallerEnvTest extends TestCase
{
    public function test_installer_makes_mysql_the_default_connection_before_migrating(): void
    {
        config(['database.default' => 'sqlite']);

        $method = new ReflectionMethod(InstallController::class, 'applyRuntimeDatabaseConfig');
        $method->setAccessible(true);
        try {
            $method->invoke(new InstallController(), [
                'db_host' => '127.0.0.1', 'db_port' => 3306, 'db_name' => 'shop', 'db_user' => 'u', 'db_pass' => 'p',
            ]);
        } catch (\Throwable $e) {
            // reconnecting to a database that does not exist here may throw; only the configuration matters
        }

        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('shop', config('database.connections.mysql.database'));
    }

    public function test_installer_replaces_placeholder_session_and_sanctum_domains(): void
    {
        $dir = sys_get_temp_dir() . '/installer-env-' . uniqid();
        File::makeDirectory($dir);
        File::put($dir . '/.env.example', implode("\n", [
            'APP_ENV=local',
            'APP_URL=https://your-domain.com',
            'SESSION_DOMAIN=your-domain.com',
            'SANCTUM_STATEFUL_DOMAINS=your-domain.com',
            'DB_CONNECTION=sqlite',
            '',
        ]));
        $original = $this->app->basePath();
        $this->app->setBasePath($dir);

        try {
            $request = Request::create('https://admin.example-shop.com/install/database', 'POST');
            $method = new ReflectionMethod(InstallController::class, 'writeEnvFile');
            $method->setAccessible(true);
            $method->invoke(new InstallController(), [
                'db_host' => '127.0.0.1', 'db_port' => 3306, 'db_name' => 'shop', 'db_user' => 'u', 'db_pass' => 'p w',
            ], $request);

            $env = File::get($dir . '/.env');
        } finally {
            $this->app->setBasePath($original);
            File::deleteDirectory($dir);
        }

        $this->assertStringContainsString("SESSION_DOMAIN=null\n", $env);
        $this->assertStringContainsString("SANCTUM_STATEFUL_DOMAINS=admin.example-shop.com\n", $env);
        $this->assertStringContainsString('APP_URL=https://admin.example-shop.com', $env);
        $this->assertStringContainsString('DB_CONNECTION=mysql', $env);
        $this->assertStringNotContainsString('your-domain.com', $env);
    }
}
