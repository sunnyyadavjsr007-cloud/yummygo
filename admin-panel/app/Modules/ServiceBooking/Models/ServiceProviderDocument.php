<?php

namespace App\Modules\ServiceBooking\Models;

use App\Modules\ServiceBooking\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A KYC document. The number is encrypted at rest; the file is on the private disk and only served via signed URLs. */
class ServiceProviderDocument extends Model
{
    protected $table = 'service_provider_documents';

    protected $fillable = ['provider_id', 'document_type', 'encrypted_document_number', 'file_path', 'original_name', 'status', 'rejection_reason', 'verified_by', 'verified_at'];

    protected $casts = ['encrypted_document_number' => 'encrypted', 'verified_at' => 'datetime'];

    protected $hidden = ['encrypted_document_number', 'file_path'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function type(): ?DocumentType
    {
        return DocumentType::tryFrom($this->document_type);
    }

    /** e.g. "XXXXXX1234": enough for the provider to recognise it, never the full number. */
    public function maskedNumber(): ?string
    {
        $n = (string) $this->encrypted_document_number;

        return $n === '' ? null : str_repeat('X', max(0, strlen($n) - 4)) . substr($n, -4);
    }
}
