<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientContact extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['client_id', 'name', 'first_name', 'last_name', 'position', 'salutation', 'addressee', 'phone', 'mobile', 'email'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
