<?php

namespace App\Backend;

use Illuminate\Auth\GenericUser;

/** The signed-in user as last reported by the backend API. Holds no password and no database link. */
class ApiUser extends GenericUser
{
    public function hasVerifiedEmail(): bool
    {
        return ! empty($this->attributes['email_verified_at']);
    }
}
