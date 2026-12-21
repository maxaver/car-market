<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class Offer extends Model
{
    protected $fillable = ['amount', 'accepted_at', 'rejected_at', 'bidder_id'];

    protected $hidden = ['offer_uniqueness_slot'];

    protected function casts(): array
    {
        return ['invalidated_at' => 'datetime'];
    }

    /**
     * @param  Builder<Offer>  $query
     * @return Builder<Offer>
     */
    public function scopeNonInvalidated(Builder $query): Builder
    {
        return $query->whereNull('invalidated_at');
    }

    /**
     * @param  Builder<Offer>  $query
     * @return Builder<Offer>
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereNull('accepted_at')->whereNull('rejected_at')->whereNull('invalidated_at');
    }

    /**
     * @param  Builder<Offer>  $query
     * @return Builder<Offer>
     */
    public function scopeInvalidated(Builder $query): Builder
    {
        return $query->whereNotNull('invalidated_at');
    }

    /**
     * @return BelongsTo<Car, $this>
     */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    /**
     * Get the user that made the offer.
     *
     * @return BelongsTo<User, $this>
     */
    public function bidder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bidder_id');
    }

    /**
     * Filters by the authenticated user.
     *
     * @param  Builder<Offer>  $query
     * @return Builder<Offer>
     */
    #[Scope]
    protected function byMe(Builder $query): Builder
    {
        return $query->where('bidder_id', Auth::user()?->id);
    }

    /**
     * Filters out the given offer.
     *
     * @param  Builder<Offer>  $query
     * @return Builder<Offer>
     */
    public function scopeExcept(Builder $query, Offer $offer): Builder
    {
        return $query->where('id', '!=', $offer->id);
    }
}
