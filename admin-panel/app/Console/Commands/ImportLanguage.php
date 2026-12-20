<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;

class ImportLanguage extends Command
{
    protected $signature = 'import:language {file : path to json file} {locale? : optional locale code} {--activate : set as active app locale} {--rtl=0 : set RTL (1=true,0=false)}';
    protected $description = 'Import a JSON language file, create language, optionally activate it and set RTL flag';

    public function handle()
    {
        $file = $this->argument('file');
        $locale = $this->argument('locale');
        $activate = $this->option('activate');
        $rtl = (bool) $this->option('rtl');

        if (!file_exists($file)) {
            $this->error('File not found: ' . $file);
            return 1;
        }

        $content = file_get_contents($file);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            $this->error('Invalid JSON file.');
            return 1;
        }

        if (!$locale) {
            $locale = pathinfo($file, PATHINFO_FILENAME);
        }

        $outDir = resource_path('lang');
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        $outPath = $outDir . DIRECTORY_SEPARATOR . $locale . '.json';
        file_put_contents($outPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info('Language file saved to: ' . $outPath);

        // ensure languages registry exists and update it
        $registryPath = resource_path('lang' . DIRECTORY_SEPARATOR . 'languages.json');
        $registry = [];
        if (file_exists($registryPath)) {
            $raw = file_get_contents($registryPath);
            $registry = json_decode($raw, true) ?: [];
        }

        // set all to inactive if activating
        if ($activate) {
            foreach ($registry as &$entry) {
                $entry['active'] = false;
            }
            unset($entry);
        }

        // add or update entry
        $found = false;
        foreach ($registry as &$entry) {
            if (($entry['locale'] ?? '') === $locale) {
                $entry['rtl'] = $rtl ? true : false;
                if ($activate) {
                    $entry['active'] = true;
                }
                $found = true;
                break;
            }
        }
        unset($entry);

        if (!$found) {
            $registry[] = [
                'locale' => $locale,
                'rtl' => $rtl ? true : false,
                'active' => $activate ? true : false,
            ];
        }

        file_put_contents($registryPath, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info('Updated languages registry: ' . $registryPath);

        if ($activate) {
            // update .env APP_LOCALE
            $envPath = base_path('.env');
            if (file_exists($envPath)) {
                $env = file_get_contents($envPath);
                if (preg_match('/^APP_LOCALE\=.*/m', $env)) {
                    $env = preg_replace('/^APP_LOCALE\=.*/m', 'APP_LOCALE=' . $locale, $env);
                } else {
                    $env .= "\nAPP_LOCALE={$locale}\n";
                }
                file_put_contents($envPath, $env);
                $this->info('Set APP_LOCALE in .env to: ' . $locale);
            } else {
                $this->warn('.env not found; please set APP_LOCALE=' . $locale . ' manually.');
            }
        }

        $this->info('Import complete.');
        return 0;
    }
}
