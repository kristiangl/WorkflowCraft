<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class LeaveEntitlement extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['user_id', 'effective_from', 'ordinary_hours_per_year', 'hours_per_leave_day', 'annual_leave_days', 'personal_leave_days'];
}
