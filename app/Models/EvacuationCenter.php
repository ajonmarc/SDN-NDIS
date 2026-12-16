<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvacuationCenter extends Model
{
    protected $fillable = [
        'municipality_id',
        'created_by',
        'center_name',
        'address',
        'image',
        'latitude',
        'longitude',
        'capacity',
        'current_occupancy',
        'status',
        'paid_rate',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'capacity' => 'integer',
            'current_occupancy' => 'integer',
            'paid_rate' => 'decimal:2',
        ];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'municipality_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function evacuationRequests(): HasMany
    {
        return $this->hasMany(EvacuationRequest::class, 'evacuation_center_id');
    }
}

