<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Owner-only access. Other users get a 404 so the resource's existence is not revealed.
 */
trait OwnerOnly
{
    public function view(User $user, Model $model): Response
    {
        return $this->owns($user, $model);
    }

    public function update(User $user, Model $model): Response
    {
        return $this->owns($user, $model);
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->owns($user, $model);
    }

    private function owns(User $user, Model $model): Response
    {
        return (int) $model->getAttribute('user_id') === (int) $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
