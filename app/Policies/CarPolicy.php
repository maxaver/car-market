<?php

namespace App\Policies;

use App\Models\Car;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class CarPolicy
{
    use HandlesAuthorization;

    public function moderate(User $user, Car $car): bool
    {
        return $user->is_admin && $user->hasVerifiedEmail();
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(?User $user, Car $car): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Car $car): bool
    {
        if ($car->by_user_id === $user->id && $user->hasVerifiedEmail()) {
            return true;
        }

        return $car->isPubliclyVisible();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Car $car): bool
    {
        return $car->sold_at === null
            && ! $car->trashed()
            && ($user->id === $car->by_user_id);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Car $car): bool
    {
        return $user->id === $car->by_user_id && $user->hasVerifiedEmail();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Car $car): bool
    {
        return $user->id === $car->by_user_id && $user->hasVerifiedEmail() && $car->trashed() && $car->deletion_origin === 'seller';
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Car $car): bool
    {
        return false;
    }
}
