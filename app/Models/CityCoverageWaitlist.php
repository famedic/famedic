<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CityCoverageWaitlist extends Model
{
    protected $table = 'city_coverage_waitlist';

    protected $fillable = [
        'email',
        'city_name',
        'state_name',
        'ip_address',
    ];
}
