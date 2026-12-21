<?php

namespace App\Policies;

use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SponsorPolicy
{
    public function viewAny(User $user): Response
    {
        return $this->allow($user);
    }

    public function view(User $user, Sponsor $sponsor): Response
    {
        return $this->allow($user);
    }

    public function create(User $user): Response
    {
        return $this->allow($user);
    }

    public function update(User $user, Sponsor $sponsor): Response
    {
        return $this->allow($user);
    }

    public function delete(User $user, Sponsor $sponsor): Response
    {
        return $this->allow($user);
    }

    /** Admin, atau ketua/koordinator di setidaknya satu event. */
    private function allow(User $user): Response
    {
        return $user->canManageAnywhere()
            ? Response::allow()
            : Response::deny('Hanya Admin, ketua, atau koordinator yang dapat mengelola data sponsor.');
    }
}