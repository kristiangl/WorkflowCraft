<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use BelongsToInstallationOrganisation;

    public const TYPES = ['annual' => 'Annual leave', 'personal' => 'Personal leave', 'unpaid' => 'Unpaid leave'];

    protected $fillable = ['user_id', 'leave_date', 'leave_type', 'hours', 'status', 'reviewed_by', 'reviewed_at', 'pay_rate'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
