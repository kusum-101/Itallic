<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One department of a company, e.g. "Purchase" (User Master > Department)
class Department extends Model
{
    protected $guarded = [];

    // The users column that keeps this name
    public const USER_COLUMN = 'department';

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
