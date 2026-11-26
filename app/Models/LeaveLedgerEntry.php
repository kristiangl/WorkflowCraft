<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class LeaveLedgerEntry extends Model
{
    use BelongsToInstallationOrganisation;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'payroll_period_id', 'leave_type', 'kind', 'hours', 'reason'];
}
