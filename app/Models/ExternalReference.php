<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class ExternalReference extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['source', 'source_type', 'source_id', 'model_type', 'model_id'];
}
