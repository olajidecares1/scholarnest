<?php

namespace App\Services;

use App\Models\RepositoryResult;
use RuntimeException;

/**
 * A push of a card that is already in the Result Repository exactly as it
 * would be published now: nothing in the result has changed since. Pushing
 * it again would only add a version that says the same thing, so it is
 * refused, and the person is told to make a change first.
 */
class ResultAlreadyPublishedException extends RuntimeException
{
    public function __construct(public readonly RepositoryResult $published)
    {
        parent::__construct('This result has already been pushed and has not changed since.');
    }
}
