<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Admin: the marketplace rules in one place, each with its range and a line of help. Every change is recorded. */
class SettingsAdminController extends Controller
{
    public function index()
    {
        $groups = [];
        foreach (MarketplaceSettings::schema() as $key => [$default, $group, $label, $type, $min, $max, $help]) {
            $current = AppSetting::getValue($key, $default);
            $groups[$group][] = compact('key', 'label', 'type', 'min', 'max', 'help', 'default') + ['value' => $type === 'bool' ? (int) (bool) (int) $current : $current];
        }

        return view('panels.service.market.settings', [
            'groups' => $groups,
            'payments' => app(\App\Modules\ServiceBooking\Finance\Gateways\GatewayFactory::class)->status(),
            'currency' => \App\Support\Currency::descriptor(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (MarketplaceSettings::schema() as $key => [$default, , $label, $type, $min, $max]) {
            $rules[$key] = $type === 'bool' ? ['nullable', 'boolean'] : ['required', 'numeric', "min:$min", "max:$max"] + ($type === 'int' ? [4 => 'integer'] : []);
        }
        $input = $request->all();
        // an unticked checkbox sends nothing: that means "off"
        foreach (MarketplaceSettings::schema() as $key => $def) {
            if ($def[3] === 'bool') {
                $input[$key] = $request->boolean($key) ? 1 : 0;
            }
        }
        $v = Validator::make($input, $rules);
        if ($v->fails()) {
            return back()->withInput()->withErrors($v);
        }

        $changed = [];
        foreach (MarketplaceSettings::schema() as $key => [$default, , , $type]) {
            $new = $type === 'bool' ? (int) $input[$key] : ($type === 'int' ? (int) $input[$key] : round((float) $input[$key], 2));
            $old = AppSetting::getValue($key, $default);
            if ((string) $new !== (string) $old && (float) $new !== (float) $old) {
                AppSetting::setValue($key, (string) $new);
                $changed[$key] = ['from' => $old, 'to' => $new];
            }
        }
        if ($changed) {
            AdminAudit::record('settings.changed', 'service_settings', null, array_map(fn ($c) => $c['from'], $changed), array_map(fn ($c) => $c['to'], $changed), null, $request->user()->id);
        }

        return back()->with('success', $changed ? count($changed) . ' setting(s) saved. They apply from now on.' : 'Nothing changed.');
    }
}
