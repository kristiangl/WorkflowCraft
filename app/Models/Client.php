<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use App\Models\Concerns\HasCustomFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use BelongsToInstallationOrganisation, HasCustomFields;

    protected $fillable = ['name', 'email', 'phone', 'website', 'abn', 'acn', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderBy('name');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(ClientAddress::class)->orderBy('type');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(WorkJob::class);
    }
}
