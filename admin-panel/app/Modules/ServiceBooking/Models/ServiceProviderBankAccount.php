<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Payout bank account. The account number is encrypted at rest and never returned in full. */
class ServiceProviderBankAccount extends Model
{
    protected $table = 'service_provider_bank_accounts';

    protected $fillable = ['provider_id', 'account_holder', 'encrypted_account_number', 'ifsc', 'bank_name', 'status', 'rejection_reason', 'verified_by', 'verified_at'];

    protected $casts = ['encrypted_account_number' => 'encrypted', 'verified_at' => 'datetime'];

    protected $hidden = ['encrypted_account_number'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function maskedNumber(): string
    {
        $n = (string) $this->encrypted_account_number;

        return str_repeat('X', max(0, strlen($n) - 4)) . substr($n, -4);
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }
}
