<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class WorkflowMaxConnection extends Model
{
    use BelongsToInstallationOrganisation;

    protected $table = 'workflowmax_connections';

    protected $fillable = ['client_id', 'client_secret'];

    protected $hidden = ['client_secret', 'access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted', 'access_token' => 'encrypted', 'refresh_token' => 'encrypted',
            'expires_at' => 'immutable_datetime', 'refresh_expires_at' => 'immutable_datetime', 'connected_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    public function connected(): bool
    {
        return $this->refresh_token !== null && $this->account_id !== null && ($this->refresh_expires_at === null || $this->refresh_expires_at->isFuture());
    }
}
