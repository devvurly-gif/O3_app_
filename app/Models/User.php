<?php

namespace App\Models;

use App\Models\Traits\BelongsToStructure;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, BelongsToStructure, LogsActivity, HasPushSubscriptions;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'role', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "Utilisateur {$eventName}");
    }

    public string $codeField = 'user_code';

    protected $fillable = [
        'name',
        'user_code',
        'email',
        'phone',
        'password',
        'role_id',
        'is_active',
        'avatar',
        'structure_id',
    ];

    protected $hidden = [
        'password', 'remember_token',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_confirmed_at',
    ];

    protected $appends = ['two_factor_enabled'];

    public function getTwoFactorEnabledAttribute(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    protected $casts = [
        'email_verified_at'        => 'datetime',
        'password'                 => 'hashed',
        'two_factor_secret'        => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at'  => 'datetime',
        'is_active'                => 'boolean',
        'dashboard_hidden_widgets' => 'array',
    ];

    // ── Role helpers ────────────────────────────────────────────────
    public function isAdmin(): bool     { return $this->role?->name === 'admin'; }
    public function isManager(): bool   { return $this->role?->name === 'manager'; }
    public function isCashier(): bool   { return $this->role?->name === 'cashier'; }
    public function isWarehouse(): bool { return $this->role?->name === 'warehouse'; }

    public function canManageStock(): bool
    {
        return $this->hasPermission('stock.manage');
    }

    // ── Permission helpers ──────────────────────────────────────────
    public function hasPermission(string $permission): bool
    {
        return $this->role?->permissions->contains('name', $permission) ?? false;
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    public function canDocument(string $type, string $action): bool
    {
        return $this->isAdmin() || $this->hasPermission("doc_{$type}.{$action}");
    }

    /** @return string[] types de documents que ce rôle peut consulter */
    public function visibleDocumentTypes(): array
    {
        return array_values(array_filter(
            array_keys(DocumentHeader::TYPE_LABELS),
            fn (string $type) => $this->canDocument($type, 'view'),
        ));
    }

    // ── Relations ─────────────────────────────────────────────────
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(StructureIncrementor::class, 'structure_id');
    }

    public function documentHeaders(): HasMany
    {
        return $this->hasMany(DocumentHeader::class, 'user_id');
    }

    public function stockMouvements(): HasMany
    {
        return $this->hasMany(StockMouvement::class, 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'user_id');
    }
}
