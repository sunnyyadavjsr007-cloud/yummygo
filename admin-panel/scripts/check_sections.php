<?php
require __DIR__ . '/../vendor/autoload.php';
 = require_once __DIR__ . '/../bootstrap/app.php';
 = ->make(Illuminate\Contracts\Console\Kernel::class);
->bootstrap();

use Illuminate\Support\Facades\DB;
 = DB::table('home_sections')
    ->select('id', 'token', 'type', 'title', 'service_type', 'enabled', 'sort_order')
    ->orderBy('service_type')
    ->orderBy('sort_order')
    ->get();

echo 'Total sections: ' . ->count() . PHP_EOL;
foreach ( as ) {
    echo sprintf('%2d | %-12s | %-24s | %-20s | %-25s | enabled=%d' . PHP_EOL,
        ->id, ->service_type ?? 'NULL', ->type, ->token, ->title ?? 'NULL', ->enabled);
}
