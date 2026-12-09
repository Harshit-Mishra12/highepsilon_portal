<?php

namespace App\Backend;

use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Session\Session;

/** Session guard over a backend token: the user is whoever the stored API token belongs to. */
class BackendGuard implements Guard
{
    use GuardHelpers;

    public function __construct(private Session $session) {}

    public function user()
    {
        $data = $this->session->get('backend.user');

        return $this->session->get('backend.token') && is_array($data) ? new ApiUser($data) : null;
    }

    public function validate(array $credentials = [])
    {
        return false; // credentials are only ever checked by the backend
    }

    public function signIn(string $token, array $user): void
    {
        $this->session->migrate(true);
        $this->session->put(['backend.token' => $token, 'backend.user' => $user]);
    }

    public function remember(?array $user): void
    {
        if ($user && $this->session->get('backend.token')) {
            $this->session->put('backend.user', $user);
        }
    }

    public function signOut(): void
    {
        $this->session->forget(['backend.token', 'backend.user', 'backend.chrome']);
        $this->session->invalidate();
        $this->session->regenerateToken();
    }
}
