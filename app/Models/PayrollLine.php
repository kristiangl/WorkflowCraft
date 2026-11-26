<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'staff_name', 'worked_hours', 'ordinary_hours', 'paid_leave_hours', 'gross_amount'];
}
