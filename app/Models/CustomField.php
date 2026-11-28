<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomField extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['name', 'type', 'options', 'for_clients', 'for_jobs'];

    protected function casts(): array
    {
        return ['options' => 'array', 'for_clients' => 'boolean', 'for_jobs' => 'boolean'];
    }

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }
}
