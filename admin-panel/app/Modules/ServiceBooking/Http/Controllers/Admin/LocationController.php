<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceCity;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\CatalogCache;
use App\Modules\ServiceBooking\Support\Geofence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin: where the marketplace operates (cities > map areas drawn as circles or polygons). Providers and services are mapped to these. */
class LocationController extends Controller
{
    /** Cities: the list, with how many areas and providers each has. */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $cities = ServiceCity::withCount('areas')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('state', 'like', "%{$q}%")))
            ->when($status === 'active', fn ($w) => $w->where('is_active', true))
            ->when($status === 'off', fn ($w) => $w->where('is_active', false))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('panels.service.market.locations', [
            'cities' => $cities, 'q' => $q, 'status' => $status,
            'kpi' => [
                'cities' => ServiceCity::count(), 'active_cities' => ServiceCity::where('is_active', true)->count(),
                'areas' => ServiceArea::count(), 'active_areas' => ServiceArea::where('is_active', true)->count(),
                'unmapped' => ServiceArea::whereNotIn('area_type', ServiceArea::GEOFENCE_TYPES)->count(),
            ],
        ]);
    }

    public function cityForm(?ServiceCity $city = null)
    {
        return view('panels.service.market.location-city-form', ['city' => $city]);
    }

    public function showCity(ServiceCity $city)
    {
        return view('panels.service.market.location-city', ['city' => $city, 'areas' => $city->areas()->orderBy('name')->get()]);
    }

    /** Every area, across cities, with filters. */
    public function areas(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $areas = ServiceArea::with('city')
            ->when($q !== '', fn ($w) => $w->where('name', 'like', "%{$q}%"))
            ->when($request->filled('city_id'), fn ($w) => $w->where('city_id', (int) $request->query('city_id')))
            ->when($request->query('status') === 'active', fn ($w) => $w->where('is_active', true))
            ->when($request->query('status') === 'off', fn ($w) => $w->where('is_active', false))
            ->when($request->query('shape') === 'circle', fn ($w) => $w->where('area_type', 'circle'))
            ->when($request->query('shape') === 'polygon', fn ($w) => $w->where('area_type', 'polygon'))
            ->when($request->query('shape') === 'legacy', fn ($w) => $w->whereNotIn('area_type', ServiceArea::GEOFENCE_TYPES))
            ->orderBy('name')->paginate(20)->withQueryString();
        $providerCounts = \DB::table('service_provider_service_areas')->whereIn('area_id', $areas->pluck('id'))->where('is_active', true)
            ->selectRaw('area_id, count(*) as n')->groupBy('area_id')->pluck('n', 'area_id');

        return view('panels.service.market.location-areas', [
            'areas' => $areas, 'cities' => ServiceCity::orderBy('name')->get(), 'providerCounts' => $providerCounts,
            'f' => $request->only(['q', 'city_id', 'status', 'shape']),
        ]);
    }

    public function showArea(ServiceArea $area)
    {
        $providers = \DB::table('service_provider_service_areas as sa')->join('service_providers as p', 'p.id', '=', 'sa.provider_id')
            ->where('sa.area_id', $area->id)->orderBy('p.display_name')->get(['p.id', 'p.display_name', 'p.status', 'sa.is_active']);

        return view('panels.service.market.location-area-show', [
            'area' => $area->load('city'), 'providers' => $providers,
            'services' => \DB::table('service_area_mappings')->where('area_id', $area->id)->count(),
        ]);
    }

    public function saveCity(Request $request, ?ServiceCity $city = null): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:80'],
        ]);
        $d['country'] = $d['country'] ?? 'India';
        $d['is_active'] = $request->boolean('is_active', true);
        $dupe = ServiceCity::where('name', $d['name'])->where('state', $d['state'] ?? null)->when($city, fn ($q) => $q->where('id', '!=', $city->id))->exists();
        if ($dupe) {
            return back()->withErrors(['name' => 'That city already exists.'])->withInput();
        }
        $city ? $city->update($d) : ($city = ServiceCity::create($d));
        AdminAudit::record($city->wasRecentlyCreated ? 'city.created' : 'city.updated', 'service_city', $city->id, null, ['name' => $city->name]);
        CatalogCache::bump();

        return redirect()->route('admin.service-panel.market.cities.show', $city)->with('success', 'City saved.');
    }

    public function deleteCity(ServiceCity $city): RedirectResponse
    {
        if (\DB::table('service_provider_service_areas')->whereIn('area_id', $city->areas()->pluck('id'))->exists()) {
            return back()->with('error', 'Providers serve areas in this city. Switch the city off instead of deleting it.');
        }
        $city->delete(); // its areas go with it (foreign key cascade)
        AdminAudit::record('city.deleted', 'service_city', $city->id);
        CatalogCache::bump();

        return redirect()->route('admin.service-panel.market.locations')->with('success', 'City removed.');
    }

    /** The map form: draw a circle or a polygon for an area. `area` set = edit, else new inside `city_id`. */
    public function areaForm(Request $request, ?ServiceArea $area = null)
    {
        $city = $area ? $area->city : ServiceCity::findOrFail((int) $request->query('city_id'));

        return view('panels.service.market.location-area', [
            'area' => $area,
            'city' => $city,
            'cities' => ServiceCity::orderBy('name')->get(),
            'others' => ServiceArea::where('is_active', true)->when($area, fn ($q) => $q->where('id', '!=', $area->id))->get(),
        ]);
    }

    public function saveArea(Request $request, ?ServiceArea $area = null): RedirectResponse
    {
        $d = $request->validate([
            'city_id' => ['required', 'integer', 'exists:service_cities,id'],
            'name' => ['required', 'string', 'max:160'],
            'area_type' => ['required', Rule::in(ServiceArea::GEOFENCE_TYPES)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_if:area_type,circle'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_if:area_type,circle'],
            'radius_km' => ['nullable', 'numeric', 'between:0.1,500', 'required_if:area_type,circle'],
            'polygon_coordinates' => ['nullable', 'required_if:area_type,polygon'],
        ], [
            'latitude.required_if' => 'Pick the centre of the area on the map.',
            'longitude.required_if' => 'Pick the centre of the area on the map.',
            'radius_km.required_if' => 'Set how far the area reaches (km).',
            'polygon_coordinates.required_if' => 'Draw the area on the map (at least 3 points).',
        ]);
        if ($d['area_type'] === 'polygon') {
            $points = Geofence::cleanPolygon($d['polygon_coordinates'] ?? null);
            if ($points === null) {
                return back()->withErrors(['polygon_coordinates' => 'Draw the area on the map with at least 3 valid points.'])->withInput();
            }
            // the centre is kept as the middle of the shape, used as a map pin and for listings
            $d['latitude'] = round(array_sum(array_column($points, 'lat')) / count($points), 7);
            $d['longitude'] = round(array_sum(array_column($points, 'lng')) / count($points), 7);
            $d['radius_km'] = null;
        } else {
            $d['polygon_coordinates'] = null;
        }
        $d['postal_code'] = null;
        $d['is_active'] = $request->boolean('is_active', true);
        $area ? $area->update($d) : ($area = ServiceArea::create($d));
        AdminAudit::record($area->wasRecentlyCreated ? 'area.created' : 'area.updated', 'service_area', $area->id, null, ['name' => $area->name, 'shape' => $area->shapeLabel()]);
        CatalogCache::bump();

        return redirect()->route('admin.service-panel.market.areas.show', $area)->with('success', 'Area saved.');
    }

    /** Quick on/off from the list. */
    public function toggleArea(ServiceArea $area): RedirectResponse
    {
        $area->update(['is_active' => ! $area->is_active]);
        AdminAudit::record('area.updated', 'service_area', $area->id, null, ['is_active' => $area->is_active]);
        CatalogCache::bump();

        return back()->with('success', $area->is_active ? 'Area switched on.' : 'Area switched off.');
    }

    public function deleteArea(ServiceArea $area): RedirectResponse
    {
        if (\DB::table('service_provider_service_areas')->where('area_id', $area->id)->exists()) {
            return back()->with('error', 'Providers serve this area. Switch it off instead of deleting it.');
        }
        $area->delete();
        AdminAudit::record('area.deleted', 'service_area', $area->id);
        CatalogCache::bump();

        return redirect()->route('admin.service-panel.market.areas')->with('success', 'Area removed.');
    }
}
