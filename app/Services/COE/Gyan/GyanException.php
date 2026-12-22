<?php

namespace App\Services\COE\Gyan;

use RuntimeException;

/** A refusal or failure in the Gyan flow; the message is safe to show the user. */
class GyanException extends RuntimeException
{
    public function __construct(string $message, private int $status = 422)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
