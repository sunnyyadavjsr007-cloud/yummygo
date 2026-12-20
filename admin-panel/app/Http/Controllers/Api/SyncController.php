<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\GlobalMenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/sync?cursor=…&limit=…
 *
 * Incremental catalogue sync for the apps. Public catalogue data only (no customer data), so every caller gets
 * the same answer. First call (no cursor) streams a snapshot page by page; after that the cursor is a position in
 * the change feed and only changes (upserts and deletions) are returned.
 *
 * Response: { version, mode: snapshot|feed, upserts: {categories,brands,stores,products}, deleted: {…ids},
 *             next_cursor, has_more, reset, server_time }
 */
class SyncController extends Controller
{
    private const ENTITIES = ['categories', 'brands', 'stores', 'products'];
    private const RETENTION_DAYS = 30;

    public function index(Request $request): JsonResponse
    {
        $limit = max(20, min(500, (int) $request->input('limit', 200)));
        $cursor = $this->decode((string) $request->input('cursor', ''));
        $reset = false;

        if (random_int(1, 40) === 1) {
            DB::table('sync_changes')->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
        }

        if ($cursor === null) {
            $cursor = ['m' => 's', 'e' => 'categories', 'a' => 0, 'u' => (int) DB::table('sync_changes')->max('id')];
        } elseif (($cursor['m'] ?? '') === 'f') {
            // A feed position older than what is still stored cannot be replayed: start over with a snapshot.
            $min = (int) DB::table('sync_changes')->min('id');
            if ($min > 0 && (int) $cursor['a'] < $min - 1) {
                $reset = true;
                $cursor = ['m' => 's', 'e' => 'categories', 'a' => 0, 'u' => (int) DB::table('sync_changes')->max('id')];
            }
        } elseif (($cursor['m'] ?? '') !== 's') {
            $cursor = ['m' => 's', 'e' => 'categories', 'a' => 0, 'u' => (int) DB::table('sync_changes')->max('id')];
            $reset = true;
        }

        $out = ['categories' => [], 'brands' => [], 'stores' => [], 'products' => []];
        $deleted = ['categories' => [], 'brands' => [], 'stores' => [], 'products' => []];

        if ($cursor['m'] === 's') {
            return $this->snapshotPage($cursor, $limit, $out, $deleted, $reset);
        }

        // ---- feed: changes after the cursor ------------------------------------------------------------
        $rows = DB::table('sync_changes')->where('id', '>', (int) $cursor['a'])->orderBy('id')->limit($limit)->get();
        $last = $rows->isEmpty() ? (int) $cursor['a'] : (int) $rows->last()->id;
        $final = [];
        foreach ($rows as $r) {
            $final[$r->entity][$r->entity_id] = $r->action; // the latest action wins
        }
        foreach ($final as $entity => $ids) {
            if (! in_array($entity, self::ENTITIES, true)) {
                continue;
            }
            $upsertIds = array_keys(array_filter($ids, fn ($a) => $a === 'upsert'));
            $present = [];
            if ($upsertIds !== []) {
                foreach ($this->query($entity)->whereIn('id', $upsertIds)->get() as $model) {
                    $out[$entity][] = $this->shape($entity, $model);
                    $present[$model->id] = true;
                }
            }
            foreach ($ids as $id => $action) {
                // gone, or no longer visible to customers (inactive, unverified, unavailable): remove it from the app
                if ($action === 'delete' || ! isset($present[$id])) {
                    $deleted[$entity][] = (int) $id;
                }
            }
        }

        return $this->respond('feed', $out, $deleted, ['m' => 'f', 'a' => $last], $rows->count() >= $limit, $reset);
    }

    private function snapshotPage(array $cursor, int $limit, array $out, array $deleted, bool $reset): JsonResponse
    {
        $entity = in_array($cursor['e'] ?? '', self::ENTITIES, true) ? $cursor['e'] : 'categories';
        $after = (int) ($cursor['a'] ?? 0);
        $models = $this->query($entity)->where('id', '>', $after)->orderBy('id')->limit($limit)->get();
        foreach ($models as $m) {
            $out[$entity][] = $this->shape($entity, $m);
        }

        if ($models->count() >= $limit) {
            $next = ['m' => 's', 'e' => $entity, 'a' => (int) $models->last()->id, 'u' => $cursor['u']];

            return $this->respond('snapshot', $out, $deleted, $next, true, $reset);
        }
        $idx = array_search($entity, self::ENTITIES, true);
        if ($idx !== false && isset(self::ENTITIES[$idx + 1])) {
            $next = ['m' => 's', 'e' => self::ENTITIES[$idx + 1], 'a' => 0, 'u' => $cursor['u']];

            return $this->respond('snapshot', $out, $deleted, $next, true, $reset);
        }
        // snapshot finished: continue from the change that was current when it started
        return $this->respond('snapshot', $out, $deleted, ['m' => 'f', 'a' => (int) $cursor['u']], false, $reset);
    }

    private function respond(string $mode, array $upserts, array $deleted, array $next, bool $more, bool $reset): JsonResponse
    {
        return response()->json([
            'success' => true,
            'version' => 1,
            'mode' => $mode,
            'upserts' => $upserts,
            'deleted' => $deleted,
            'next_cursor' => $this->encode($next),
            'has_more' => $more,
            'reset' => $reset,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** Only what customers can see. */
    private function query(string $entity)
    {
        return match ($entity) {
            'categories' => GlobalMenuCategory::query()->where('is_active', true),
            'brands' => Brand::query()->where('is_active', true),
            'stores' => Restaurant::query()->where('is_verified', true),
            default => MenuItem::query()
                ->with('restaurant:id,service_type')
                ->where('is_available', true)
                ->where(fn ($q) => $q->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                ->whereHas('restaurant', fn ($r) => $r->where('is_verified', true)),
        };
    }

    private function shape(string $entity, $m): array
    {
        $img = static fn ($p) => $p ? MediaStorage::url($p) : null;

        return match ($entity) {
            'categories' => [
                'id' => $m->id, 'parent_id' => $m->parent_id, 'name' => $m->name, 'service_type' => $m->service_type,
                'description' => $m->description, 'image' => $img($m->image), 'display_order' => (int) $m->display_order,
            ],
            'brands' => [
                'id' => $m->id, 'name' => $m->name, 'service_type' => $m->service_type, 'image' => $img($m->image),
                'display_order' => (int) $m->display_order,
            ],
            'stores' => [
                'id' => $m->id, 'name' => $m->name, 'service_type' => $m->service_type, 'cuisine' => $m->cuisine,
                'city' => $m->city, 'rating' => (float) $m->rating, 'delivery_time' => $m->delivery_time,
                'is_open' => (bool) $m->is_open, 'latitude' => $m->latitude, 'longitude' => $m->longitude,
                'image' => $img($m->logo_image ?: $m->cover_image),
            ],
            default => (function () use ($m, $img) {
                $price = (float) ($m->discounted_price ?: $m->price);
                $mrp = (float) $m->price;
                $custom = is_array($m->custom_fields) ? $m->custom_fields : [];

                return [
                    'id' => $m->id, 'restaurant_id' => $m->restaurant_id, 'service_type' => $m->restaurant?->service_type, 'category_id' => $m->category_id, 'brand_id' => $m->brand_id,
                    'name' => $m->name, 'description' => $m->description ?? '', 'unit' => $custom['unit'] ?? ($custom['weight'] ?? ''),
                    'price' => $price, 'mrp' => $mrp, 'discount_percent' => ($mrp > $price && $mrp > 0) ? (int) round((($mrp - $price) / $mrp) * 100) : 0,
                    'rating' => (float) ($m->rating ?? 0), 'is_veg' => (bool) ($m->is_veg ?? true), 'is_bestseller' => (bool) $m->is_bestseller,
                    'image' => $m->image ? $img($m->image) : null, 'updated_at' => optional($m->updated_at)->toIso8601String(),
                ];
            })(),
        };
    }

    private function encode(array $c): string
    {
        return rtrim(strtr(base64_encode(json_encode($c)), '+/', '-_'), '=');
    }

    private function decode(string $s): ?array
    {
        if ($s === '') {
            return null;
        }
        $j = json_decode(base64_decode(strtr($s, '-_', '+/')), true);

        return is_array($j) && isset($j['m']) ? $j : null;
    }
}
