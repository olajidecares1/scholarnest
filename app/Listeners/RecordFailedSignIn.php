<?php

namespace App\Listeners;

use App\Services\Security\SignInWatch;
use Illuminate\Auth\Events\Failed;

/** Every portal's failed sign-in, for the Security page. See SignInWatch. */
class RecordFailedSignIn
{
    public function __construct(private readonly SignInWatch $watch) {}

    public function handle(Failed $event): void
    {
        $this->watch->failed(request(), (string) $event->guard, $event->credentials, $event->user);
    }
}
