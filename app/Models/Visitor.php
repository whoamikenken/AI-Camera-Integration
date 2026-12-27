<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

class Visitor extends Model
{
    use Auditable, HasFactory;

    protected array $auditExclude = [
        'photo_base64',
    ];

    protected $fillable = [
        'id',
        'organization_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'company',
        'id_type',
        'id_number',
        'photo_path',
        'photo_base64',
        'camera_person_sn',
        'source_stranger_snap_id',
        'is_blocked',
        'block_reason',
        'notes',
        'biometric_consent_at',
        'biometric_consent_version',
    ];

    protected $hidden = [
        'photo_base64',
    ];

    protected $casts = [
        'is_blocked' => 'boolean',
        'source_stranger_snap_id' => 'integer',
        'biometric_consent_at' => 'datetime',
    ];

    protected $appends = [
        'name',
        'full_name',
        'photo_url',
        'is_watchlisted',
        'has_face_profile',
    ];

    public function getNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getFullNameAttribute(): string
    {
        return $this->name;
    }

    public function getIsWatchlistedAttribute(): bool
    {
        return (bool) $this->is_blocked;
    }

    public function getHasFaceProfileAttribute(): bool
    {
        return !empty($this->photo_path) || !empty($this->photo_base64);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!empty($this->photo_path)) {
            $value = $this->photo_path;
            if (str_starts_with($value, 'data:') || str_starts_with($value, 'blob:') || str_contains($value, 'signature=')) {
                return $value;
            }
            if (filter_var($value, FILTER_VALIDATE_URL) && !str_contains($value, '/api/media/') && !str_contains($value, '/storage/')) {
                return $value;
            }

            $path = ltrim(preg_replace('#^.*?/api/media/#', '', preg_replace('#^.*?/storage/#', '', $value)), '/');
            $path = explode('?', $path)[0];

            try {
                return URL::temporarySignedRoute('media.show', now()->addHours(2), ['path' => $path]);
            } catch (\Throwable $e) {
                return asset('storage/' . $path);
            }
        }
        if (!empty($this->photo_base64)) {
            if (str_starts_with($this->photo_base64, 'data:image')) {
                return $this->photo_base64;
            }
            return 'data:image/jpeg;base64,' . $this->photo_base64;
        }
        return null;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function latestVisit(): HasOne
    {
        return $this->hasOne(Visit::class)->latestOfMany();
    }

    public function sourceStrangerSnap(): BelongsTo
    {
        return $this->belongsTo(StrangerSnap::class, 'source_stranger_snap_id');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class, 'visitor_id');
    }
}
