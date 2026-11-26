<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class PayrollPeriod extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['start_date', 'end_date', 'locked_at', 'locked_by'];

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public static function checkDate(string $date, string $field = 'entry_date'): void
    {
        if (self::whereNotNull('locked_at')->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()) {
            throw ValidationException::withMessages([$field => 'This date belongs to a locked payroll period.']);
        }
    }
}
