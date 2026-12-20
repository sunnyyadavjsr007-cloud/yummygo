<?php

namespace App\Modules\ServiceBooking\Support;

/** Plain map geometry for service areas: distance, circle and polygon containment. No framework, easy to test. */
class Geofence
{
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function inCircle(float $centerLat, float $centerLng, float $radiusKm, float $lat, float $lng): bool
    {
        return $radiusKm > 0 && self::distanceKm($centerLat, $centerLng, $lat, $lng) <= $radiusKm;
    }

    /** Ray casting. Points are [['lat'=>..,'lng'=>..], ...]; fewer than 3 points never contains anything. */
    public static function inPolygon(array $points, float $lat, float $lng): bool
    {
        $n = count($points);
        if ($n < 3) {
            return false;
        }
        $inside = false;
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $yi = (float) $points[$i]['lat'];
            $xi = (float) $points[$i]['lng'];
            $yj = (float) $points[$j]['lat'];
            $xj = (float) $points[$j]['lng'];
            if ((($yi > $lat) !== ($yj > $lat)) && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * Cleans what the map form posts (a JSON string or an array) into a list of valid points, or null when it is not a
     * usable polygon (fewer than 3 points, or a coordinate out of range).
     *
     * @return list<array{lat:float,lng:float}>|null
     */
    public static function cleanPolygon(mixed $raw): ?array
    {
        $list = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($list) || count($list) < 3 || count($list) > 500) {
            return null;
        }
        $out = [];
        foreach ($list as $p) {
            if (! is_array($p) || ! isset($p['lat'], $p['lng']) || ! is_numeric($p['lat']) || ! is_numeric($p['lng'])) {
                return null;
            }
            $lat = (float) $p['lat'];
            $lng = (float) $p['lng'];
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                return null;
            }
            $out[] = ['lat' => round($lat, 7), 'lng' => round($lng, 7)];
        }

        return $out;
    }
}
