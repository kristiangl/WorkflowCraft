<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Organisation extends Model
{
    public const DEFAULT_ID = 1;

    public const DEFAULT_TIMEZONE = 'Australia/Perth';

    protected $fillable = ['name', 'abn', 'address', 'timezone', 'payment_instructions'];

    private static ?int $acting = null;

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public static function currentId(): int
    {
        $id = request()->attributes->get('organisation_membership')?->organisation_id ?? self::$acting;
        if ($id === null) {
            throw new LogicException('No organisation is selected. Use Organisation::actingAs() outside a signed-in request.');
        }

        return $id;
    }

    /**
     * Run code for an explicit organisation, such as console commands and seeders.
     */
    public static function actingAs(int $id, callable $callback): mixed
    {
        $previous = self::$acting;
        self::$acting = $id;
        try {
            return $callback();
        } finally {
            self::$acting = $previous;
        }
    }

    public static function useByDefault(?int $id): void
    {
        self::$acting = $id;
    }

    public static function current(): self
    {
        return self::findOrFail(self::currentId());
    }

    public static function installation(): self
    {
        return self::findOrFail(self::DEFAULT_ID);
    }

    public static function timezone(): string
    {
        $membership = request()->attributes->get('organisation_membership');
        $timezone = $membership?->organisation?->timezone;
        if ($timezone === null && ($membership || self::$acting !== null)) {
            $timezone = self::whereKey(self::currentId())->value('timezone');
        }

        return $timezone ?: self::DEFAULT_TIMEZONE;
    }

    public static function today(): string
    {
        return now(self::timezone())->toDateString();
    }
}
