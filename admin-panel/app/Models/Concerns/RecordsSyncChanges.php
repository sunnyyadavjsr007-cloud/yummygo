<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a row to `sync_changes` whenever the model is saved or deleted, so apps can sync only what changed.
 * The model sets `public const SYNC_ENTITY = 'products';`.
 */
trait RecordsSyncChanges
{
    public static function bootRecordsSyncChanges(): void
    {
        static::saved(fn ($m) => static::recordSyncChange($m, 'upsert'));
        static::deleted(fn ($m) => static::recordSyncChange($m, 'delete'));
    }

    protected static function recordSyncChange($model, string $action): void
    {
        try {
            static $has = null;
            $has ??= Schema::hasTable('sync_changes');
            if (! $has) {
                return;
            }
            DB::table('sync_changes')->insert([
                'entity' => static::SYNC_ENTITY,
                'entity_id' => $model->getKey(),
                'action' => $action,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Never let change tracking break a save; the app's periodic full resync heals any gap.
        }
    }
}
