<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    use BelongsToInstallationOrganisation;

    protected $fillable = ['created_by', 'name', 'description', 'type', 'definition', 'viewer_ids', 'viewer_access'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'viewer_ids' => 'array'];
    }

    public function visibleTo(User $user): bool
    {
        return $user->organisationRole() === 'admin' || in_array($user->id, $this->viewer_ids ?? [], true);
    }
}
