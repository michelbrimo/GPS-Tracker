<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    use HasFactory;

    protected $fillable = ['imei', 'name', 'phone_number', 'is_active'];

    public function locations(): HasMany
    {
        return $this->hasMany(GpsLocation::class);
    }

    public function latestLocation()
    {
        return $this->hasOne(GpsLocation::class)->latest();
    }

}
