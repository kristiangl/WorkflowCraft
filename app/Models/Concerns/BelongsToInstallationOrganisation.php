<?php

namespace App\Models\Concerns;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToInstallationOrganisation
{
    protected static function bootBelongsToInstallationOrganisation(): void
    {
        static::addGlobalScope('organisation', function (Builder $query): void {
            $query->where($query->getModel()->qualifyColumn('organisation_id'), Organisation::DEFAULT_ID);
        });
    }
}
