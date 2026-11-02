<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Database\Factories\CarFactory;

class CarImage extends Model
{
    /** @use HasFactory<CarFactory> */
    use HasFactory;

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
        return asset("storage/{$this->filename}");
    }
}
