<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements PasskeyUser
{
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged(['role', 'base_pay_rate'])) {
                // The existing single-organisation flows still use these account fields.
                $user->memberships()->updateOrCreate(
                    ['organisation_id' => Organisation::DEFAULT_ID],
                    ['role' => $user->role ?? 'staff', 'base_pay_rate' => $user->base_pay_rate ?? 0, 'accepted_at' => now()],
                );
            }
        });
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public function scopeInCurrentOrganisation(Builder $query): Builder
    {
        return $query->whereHas('memberships', fn ($membership) => $membership
            ->accepted()->where('organisation_id', Organisation::currentId()));
    }

    public function organisationRole(): ?string
    {
        $membership = request()->attributes->get('organisation_membership');

        return $membership?->user_id === $this->id ? $membership->role : null;
    }

    public function canManageJobs(): bool
    {
        return $this->is_active && in_array($this->organisationRole(), ['admin', 'manager'], true);
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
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
            'is_active' => 'boolean',
        ];
    }
}
