<?php

namespace App\Models\Concerns;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToInstallationOrganisation
{
    protected static function bootBelongsToInstallationOrganisation(): void
    {
        static::creating(function ($model): void {
            $model->organisation_id = Organisation::currentId();
        });

        static::addGlobalScope('organisation', function (Builder $query): void {
            $query->where($query->getModel()->qualifyColumn('organisation_id'), Organisation::currentId());
        });
    }
}
