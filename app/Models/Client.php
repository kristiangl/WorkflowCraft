<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['name'];
}
