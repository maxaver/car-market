<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Database\Factories\CarFactory;

/**
 * @method static Builder<Car> withoutSold()
 * @method static Builder<Car> mostRecent()
 * @method static Builder<Car> filterCars(String[] $filters)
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

    /** @var string[] $sortable */
    protected $sortable = [
        'price',
        'created_at',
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

    /**
     * 
     * 
     * @return HasMany<Offer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'car_id');
    }

    /**
     * Returns most recent added cars.
     * 
     * @param Builder<Car> $query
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
     * @param Builder<Car> $query
     * @param array{
     * priceFrom?: string, 
     * priceTo?: string, 
     * deleted?: bool, 
     * by?: string, 
     * order?: 'asc'|'desc'
     * } $filters
     * @return Builder<Car>
     */
    #[Scope]
    protected function filterCars(Builder $query, array $filters): Builder
    {
        return $query->when(
            $filters['priceFrom'] ?? false,
            fn($query, $value) => $query->where('price', '>=', $value)
        )->when(
            $filters['priceTo'] ?? false,
            fn($query, $value) => $query->where('price', '<=', $value)
        )->when(
            $filters['deleted'] ?? false,
            fn($query, $value) => $query->withTrashed()
        )->when(
            $filters['by'] ?? null,
            fn($query, $value) => !in_array($value, $this->sortable)
                ? $query :
                $query->orderBy($value, $filters['order'] ?? 'desc')
        );
    }

    /**
     * Returns collection of unsold cars.
     * 
     * @param Builder<Car> $query
     * @return Builder<Car>
     */
    #[Scope]
    protected function withoutSold(Builder $query): Builder
    {
        return $query->whereNull('sold_at');
    }
}
