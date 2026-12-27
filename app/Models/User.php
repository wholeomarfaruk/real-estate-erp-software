<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\HasNotifications;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasPushSubscriptions;
    use HasRoles;
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;
    use HasNotifications, Notifiable {
        HasNotifications::unreadNotifications insteadof Notifiable;
        Notifiable::unreadNotifications as unreadDatabaseNotifications;
    }
    use HasProfilePhoto;
    use SoftDeletes;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'profile_photo_path',
        'phone',
        'country_code',
        'address',
        'bio',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'phone_verified_at' => 'datetime',
        ];
    }
    // User has many panels
    public function panels()
    {
        return $this->belongsToMany(Panel::class);
    }

    public function hasPanel(string $panelSlug): bool
    {
        return $this->panels()->where('slug', $panelSlug)->exists();
    }
    //roleName
    public function roleName(): ?string
    {
        return $this->getRoleNames()->first();
    }

    public function isClient(): bool
    {
        return $this->hasRole('client');
    }

    public function clientOtpVerifications(): HasMany
    {
        return $this->hasMany(ClientOtpVerification::class);
    }

    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Users linked to an active employee record (for engineer / staff assignment dropdowns).
     * Any ids in $alwaysInclude are kept so a currently-assigned user still shows on edit.
     */
    public function scopeAssignableEmployees($query, array $alwaysInclude = [])
    {
        $alwaysInclude = array_values(array_filter($alwaysInclude));

        return $query->where(function ($q) use ($alwaysInclude) {
            $q->whereHas('employee', fn ($e) => $e->where('status', 'active'));
            if ($alwaysInclude) {
                $q->orWhereIn('id', $alwaysInclude);
            }
        });
    }

    /**
     * Users who can be put on a project: engineers by role, and active employees.
     * Ids in $alwaysInclude are kept so a currently-assigned user still shows on edit.
     */
    public function scopeAssignableToProject($query, array $alwaysInclude = [])
    {
        return $query->where(fn ($q) => $q
            ->assignableEmployees($alwaysInclude)
            ->orWhereHas('roles', fn ($r) => $r->whereIn('name', ['engineer', 'chiefengineer'])));
    }

    /** Site engineers see only the projects and stores they work on. */
    public function seesOnlyOwnProjects(): bool
    {
        return $this->hasRole('engineer')
            && ! $this->hasAnyRole(['superadmin', 'admin', 'chairman', 'md', 'chiefengineer', 'accounts']);
    }

    /** Chief engineers see the projects they are assigned to, but the stock and requests of every store. */
    public function seesOnlyAssignedProjects(): bool
    {
        return $this->seesOnlyOwnProjects()
            || ($this->hasRole('chiefengineer') && ! $this->hasAnyRole(['superadmin', 'admin', 'chairman', 'md', 'accounts']));
    }

    public function managedStores(): HasMany
    {
        return $this->hasMany(Store::class, 'manager_user_id');
    }

    public function assignedStores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_user')
            ->withPivot(['is_primary'])
            ->withTimestamps();
    }

    public function canAccessStore(int $storeId): bool
    {
        if ($this->hasRole('superadmin') || $this->can('inventory.stock.report.view')) {
            return true;
        }

        return $this->managedStores()->whereKey($storeId)->exists()
            || $this->assignedStores()->where('stores.id', $storeId)->exists();
    }
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'engineer_projects', 'user_id', 'project_id');
    }

}
