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

    public static function installation(): self
    {
        return self::findOrFail(self::DEFAULT_ID);
    }
}
