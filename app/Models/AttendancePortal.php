<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendancePortal extends Model
{
    public const LOCATION_METHODS = ['qr', 'link', 'nfc_tag'];

    protected $hidden = ['token_hash', 'geo_reference'];

    protected $fillable = ['session_id', 'opens_at', 'expires_at', 'closed_at', 'enabled_methods', 'token_hash', 'access_modality', 'geo_reference', 'qr_location_required', 'location_required'];

    protected function casts(): array
    {
        return ['opens_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'enabled_methods' => 'array', 'geo_reference' => 'array', 'qr_location_required' => 'boolean', 'location_required' => 'boolean'];
    }

    public function validatesLocationFor(string $method): bool
    {
        return in_array($method, self::LOCATION_METHODS, true)
            && ($this->location_required ?? ($method !== 'qr' || $this->qr_location_required !== false));
    }

    public function needsLocationReference(): bool
    {
        return array_any($this->enabled_methods ?? [], fn (string $method) => $this->validatesLocationFor($method));
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'session_id');
    }

    public function readerSessions(): HasMany
    {
        return $this->hasMany(ReaderSession::class, 'portal_id');
    }
}
