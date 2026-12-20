<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\SystemUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class SystemUpdateController extends Controller
{
    public function index()
    {
        return view('admin.system-updates.index', [
            'currentVersion' => AppSetting::getValue('app_current_version', '1.0.0'),
            'updates' => SystemUpdate::orderByDesc('created_at')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'version' => 'required|string|max:30',
            'notes' => 'nullable|string|max:2000',
            'package' => 'required|file|mimes:zip|max:51200',
        ]);

        $file = $request->file('package');
        $storedPath = $file->storeAs('updates', $validated['version'].'-'.now()->format('YmdHis').'.zip', 'local');

        $update = SystemUpdate::create([
            'version' => $validated['version'],
            'notes' => $validated['notes'] ?? null,
            'filename' => $file->getClientOriginalName(),
            'status' => 'applied',
        ]);

        try {
            $migrationsRun = $this->applyMigrationsFromPackage(Storage::disk('local')->path($storedPath));

            $update->update([
                'migrations_run' => $migrationsRun,
                'status' => 'applied',
                'applied_at' => now(),
            ]);

            AppSetting::setValue('app_current_version', $validated['version']);

            return redirect()->route('admin.system-updates.index')
                ->with('success', "Update {$validated['version']} applied successfully.".($migrationsRun ? " {$migrationsRun} migration(s) ran." : ''));
        } catch (\Throwable $e) {
            $update->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return redirect()->route('admin.system-updates.index')
                ->with('error', 'Update failed: '.$e->getMessage());
        }
    }

    /**
     * Extract any database/migrations/*.php files bundled in the update zip,
     * copy them into the application's migrations folder, and run them.
     * Only plain filenames directly under database/migrations are accepted
     * (no nested paths, no path traversal) to keep this a strictly additive
     * operation rather than an arbitrary file overwrite.
     */
    private function applyMigrationsFromPackage(string $zipPath): int
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('The uploaded file is not a valid zip archive.');
        }

        $copied = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);

                if (! preg_match('#^database/migrations/([A-Za-z0-9_]+\.php)$#', $entry, $matches)) {
                    continue;
                }

                $filename = $matches[1];
                $contents = $zip->getFromName($entry);

                if ($contents === false || ! str_contains($contents, 'Migration')) {
                    continue;
                }

                $destination = database_path('migrations/'.$filename);

                if (File::exists($destination)) {
                    continue; // never overwrite an existing migration
                }

                File::put($destination, $contents);
                $copied[] = $filename;
            }
        } finally {
            $zip->close();
        }

        if (empty($copied)) {
            return 0;
        }

        Artisan::call('migrate', ['--force' => true]);

        return count($copied);
    }
}
