<?php

namespace App\Listeners;

use App\Services\Security\SignInWatch;
use Illuminate\Auth\Events\Attempting;

/** An account locked for password guessing cannot sign in. See SignInWatch. */
class RefuseLockedAccount
{
    public function __construct(private readonly SignInWatch $watch) {}

    public function handle(Attempting $event): void
    {
        $this->watch->refuseIfLocked((string) $event->guard, $event->credentials);
    }
}
