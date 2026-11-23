<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarImage extends Model
{
    protected $fillable = ['filename'];

    protected $appends = ['src'];

    /**
     * Get the car that owns the image.
     *
     * @return BelongsTo<Car, $this>
     */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function getSrcAttribute(): string
    {
        return route('car.image.show', $this, absolute: false);
    }
}
