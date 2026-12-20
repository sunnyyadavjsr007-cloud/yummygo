<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One money movement. Append-only: a row is never updated or deleted; a mistake is corrected by a new entry. */
class LedgerEntry extends Model
{
    public $timestamps = false;

    protected $table = 'service_ledger_entries';

    protected $guarded = [];

    protected $casts = ['amount_minor' => 'integer', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Ledger entries cannot be deleted.'));
    }
}
