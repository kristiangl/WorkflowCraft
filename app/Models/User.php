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
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public function scopeInCurrentOrganisation(Builder $query): Builder
    {
        return $query->whereHas('memberships', fn ($membership) => $membership
            ->active()->where('organisation_id', Organisation::currentId()));
    }

    /** Include suspended members, whose time, leave and pay history still needs handling. */
    public function scopeEverInCurrentOrganisation(Builder $query): Builder
    {
        return $query->whereHas('memberships', fn ($membership) => $membership
            ->accepted()->where('organisation_id', Organisation::currentId()));
    }

    public function joinOrganisation(int $organisationId, string $role, string|int|float $basePayRate = 0): OrganisationMembership
    {
        return $this->memberships()->create([
            'organisation_id' => $organisationId, 'role' => $role, 'base_pay_rate' => $basePayRate, 'accepted_at' => now(),
        ]);
    }

    /**
     * Whether this reviewer may approve their own submission. That is allowed only when
     * nobody else in the organisation holds a reviewing role, so small teams are not blocked.
     */
    public function maySelfReview(array $roles = ['admin', 'manager']): bool
    {
        // Small teams can turn the four-eyes rule off (Settings → General → Reviews).
        if (Organisation::option('self_review')) {
            return true;
        }

        return ! OrganisationMembership::active()->where('organisation_id', Organisation::currentId())
            ->whereIn('role', $roles)->where('user_id', '!=', $this->id)->exists();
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
        'calendar_url',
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
            'calendar_url' => 'encrypted',
        ];
    }
}
