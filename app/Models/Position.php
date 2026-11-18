<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One position (job title) of a company, e.g. "Vendor Executive" (User Master > Position)
class Position extends Model
{
    protected $guarded = [];

    // The users column that keeps this name (the "Designation" of the user form)
    public const USER_COLUMN = 'role';

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
