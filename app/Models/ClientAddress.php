<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class ClientAddress extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['client_id', 'type', 'line1', 'city', 'state', 'postcode', 'country'];

    public function formatted(): string
    {
        return implode(', ', array_filter([$this->line1, trim($this->city.' '.$this->state.' '.$this->postcode), $this->country]));
    }
}
