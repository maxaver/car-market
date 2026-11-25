<?php

namespace App\Models;

use Database\Factories\CarFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @method static Builder<Car> withoutSold()
 * @method static Builder<Car> mostRecent()
 */
class Car extends Model
{
    /** @use HasFactory<CarFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'year',
        'brand',
        'model',
        'type',
        'price',
        'by_user_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id');
    }

    /**
     * @return HasMany<CarImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(CarImage::class);
    }

    /** @return HasOne<CarImage, $this> */
    public function representativeImage(): HasOne
    {
        return $this->hasOne(CarImage::class)->oldestOfMany();
    }

    /**
     * @return HasMany<Offer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'car_id');
    }

    /**
     * Returns most recent added cars.
     *
     * @param  Builder<Car>  $query
     * @return Builder<Car>
     */
    #[Scope]
    protected function mostRecent(Builder $query): Builder
    {
        return $query->orderByDesc('created_at');
    }

    /**
     * Applies filters to the collection of cars.
     *
     * @param  Builder<Car>  $query
     * @param array{
     * priceFrom?: int|null,
     * priceTo?: int|null,
     * deleted?: bool
     * } $filters
     * @return Builder<Car>
     */
    #[Scope]
    protected function filterCars(Builder $query, array $filters): Builder
    {
        if (isset($filters['priceFrom'])) {
            $query->where('price', '>=', $filters['priceFrom']);
        }

        if (isset($filters['priceTo'])) {
            $query->where('price', '<=', $filters['priceTo']);
        }

        return $query->when(
            $filters['deleted'] ?? false,
            fn ($query) => $query->withTrashed()
        );
    }

    /**
     * Returns collection of unsold cars.
     *
     * @param  Builder<Car>  $query
     * @return Builder<Car>
     */
    #[Scope]
    protected function withoutSold(Builder $query): Builder
    {
        return $query->whereNull('sold_at');
    }
}
