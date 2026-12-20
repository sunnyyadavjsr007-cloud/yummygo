<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\TranslationExtractor;

class ExtractTranslations extends Command
{
    protected $signature = 'extract:translations {locale : locale code for output (eg. en)} {--out= : optional output file path}';
    protected $description = 'Extract hardcoded user-visible text from Blade views into a JSON language file';

    public function handle()
    {
        $locale = $this->argument('locale');
        $out = $this->option('out');

        $this->info('Scanning Blade views for hardcoded text...');
        $extractor = new TranslationExtractor();
        $translations = $extractor->extractFromViews();

        if (empty($translations)) {
            $this->info('No texts found to extract.');
            return 0;
        }

        $path = $extractor->saveJson($locale, $translations, $out);
        $this->info("Saved translations to: $path");
        return 0;
    }
}
