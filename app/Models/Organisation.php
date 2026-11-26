<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organisation extends Model
{
    public const DEFAULT_ID = 1;

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public static function currentId(): int
    {
        return request()->attributes->get('organisation_membership')?->organisation_id ?? self::DEFAULT_ID;
    }

    public static function current(): self
    {
        return self::findOrFail(self::currentId());
    }

    public static function installation(): self
    {
        return self::findOrFail(self::DEFAULT_ID);
    }
}
