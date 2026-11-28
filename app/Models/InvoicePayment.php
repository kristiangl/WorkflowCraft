<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoicePayment extends Model
{
    protected $fillable = ['paid_on', 'amount_cents', 'reference'];

    protected function casts(): array
    {
        return ['paid_on' => 'immutable_date', 'amount_cents' => 'integer'];
    }
}
