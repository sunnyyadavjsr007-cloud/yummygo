<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('app_settings')
            ->where('key', 'assistant_voice_model')
            ->whereIn('value', ['gemini-2.0-flash', 'gemini-live-2.5-flash-preview'])
            ->update(['value' => 'gemini-3.1-flash-live-preview']);
    }

    public function down(): void
    {
        DB::table('app_settings')
            ->where('key', 'assistant_voice_model')
            ->where('value', 'gemini-3.1-flash-live-preview')
            ->update(['value' => 'gemini-live-2.5-flash-preview']);
    }
};
