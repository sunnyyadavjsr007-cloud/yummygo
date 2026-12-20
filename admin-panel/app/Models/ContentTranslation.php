<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentTranslation extends Model
{
    public const LANGUAGES = ['hi' => 'Hindi', 'es' => 'Spanish', 'ar' => 'Arabic', 'ur' => 'Urdu'];

    protected $fillable = ['source_hash', 'source', 'hi', 'es', 'ar', 'ur', 'hits', 'is_manual', 'last_seen_at'];

    protected $casts = ['is_manual' => 'boolean', 'last_seen_at' => 'datetime'];

    public static function hashOf(string $source): string
    {
        return sha1(trim($source));
    }
}
