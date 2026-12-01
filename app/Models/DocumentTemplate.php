<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstallationOrganisation;
use Illuminate\Database\Eloquent\Model;

class DocumentTemplate extends Model
{
    use BelongsToInstallationOrganisation;

    public const KINDS = ['invoice' => 'Invoice', 'report' => 'Report', 'payroll' => 'Payroll'];

    protected $fillable = ['kind', 'title', 'footer', 'colour', 'docx_path', 'layout', 'logo_path'];

    protected function casts(): array
    {
        return ['layout' => 'array'];
    }
}
