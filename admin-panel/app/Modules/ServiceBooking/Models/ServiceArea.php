<?php

namespace App\Modules\ServiceBooking\Models;

use App\Modules\ServiceBooking\Support\Geofence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where the marketplace works. A geofence is a map shape: 'circle' (centre + radius) or 'polygon' (drawn points); a
 * customer is inside it when their address coordinates fall within the shape. The older 'city' / 'zone' / 'pincode'
 * types (matched by text, no map shape) keep working until an admin redraws them on the map.
 */
class ServiceArea extends Model
{
    public const GEOFENCE_TYPES = ['circle', 'polygon'];

    protected $table = 'service_areas';

    protected $fillable = ['city_id', 'name', 'area_type', 'postal_code', 'latitude', 'longitude', 'radius_km', 'polygon_coordinates', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'radius_km' => 'float'];

    public function city(): BelongsTo
    {
        return $this->belongsTo(ServiceCity::class, 'city_id');
    }

    public function isGeofence(): bool
    {
        return in_array($this->area_type, self::GEOFENCE_TYPES, true);
    }

    /** @return list<array{lat:float,lng:float}>|null */
    public function polygonPoints(): ?array
    {
        return Geofence::cleanPolygon($this->polygon_coordinates);
    }

    public function setPolygonCoordinatesAttribute(mixed $value): void
    {
        $clean = Geofence::cleanPolygon($value);
        $this->attributes['polygon_coordinates'] = $clean ? json_encode($clean) : null;
    }

    public function containsPoint(float $lat, float $lng): bool
    {
        if ($this->area_type === 'circle') {
            return $this->latitude !== null && $this->longitude !== null
                && Geofence::inCircle((float) $this->latitude, (float) $this->longitude, (float) $this->radius_km, $lat, $lng);
        }
        if ($this->area_type === 'polygon') {
            $pts = $this->polygonPoints();

            return $pts !== null && Geofence::inPolygon($pts, $lat, $lng);
        }

        return false;
    }

    /** A short human description for lists: "Circle, 5 km" / "Polygon, 6 points" / the legacy type. */
    public function shapeLabel(): string
    {
        return match ($this->area_type) {
            'circle' => 'Circle, ' . rtrim(rtrim(number_format((float) $this->radius_km, 2), '0'), '.') . ' km',
            'polygon' => 'Polygon, ' . count($this->polygonPoints() ?? []) . ' points',
            default => ucfirst((string) $this->area_type) . ' (text match, not on the map)',
        };
    }
}
