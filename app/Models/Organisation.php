<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Organisation extends Model
{
    public static function installation(): self
    {
        return self::findOrFail(1);
    }
}
