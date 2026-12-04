<?php

namespace Mchervenkov\Inout\Models;

use Illuminate\Database\Eloquent\Model;

class CarrierInoutTracking extends Model
{
    protected $fillable = [
        'parcel_id',
        'carrier_signature',
        'carrier_account',
        'test_mode',
        'meta',
    ];

    protected $casts = [
        'test_mode' => 'integer',
        'meta' => 'array',
    ];
}
