<?php

namespace App\Http\Controllers\Admin\Panel;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;

class PanelSwitchController extends Controller
{
    /** panel key => [service slug required (null = always), landing route] */
    public const PANELS = [
        'main' => ['service' => null, 'route' => 'admin.dashboard'],
        'ride' => ['service' => 'parcel', 'route' => 'admin.ride-panel.dashboard'],
        'service' => ['service' => 'services', 'route' => 'admin.service-panel.dashboard'],
    ];

    public function switch(Request $request)
    {
        $data = $request->validate(['panel' => ['required', 'in:main,ride,service']]);
        $panel = $data['panel'];
        $cfg = self::PANELS[$panel];

        if ($cfg['service'] && ! Service::isEnabled($cfg['service'])) {
            return back()->with('error', 'That service is disabled. Enable it from Admin → Services first.');
        }

        $request->session()->put('admin_panel', $panel);

        return redirect()->route($cfg['route']);
    }

    /** Current panel key, or null when the admin still has to choose. */
    public static function current(): ?string
    {
        $panel = session('admin_panel');

        return isset(self::PANELS[$panel]) ? $panel : null;
    }

    /** @return array<string,bool> panel => available */
    public static function available(): array
    {
        $enabled = Service::enabledSlugs();

        return [
            'main' => true,
            'ride' => in_array('parcel', $enabled, true),
            'service' => in_array('services', $enabled, true),
        ];
    }
}
