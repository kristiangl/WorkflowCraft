<?php

namespace App\Services\WorkflowMaxApi;

use RuntimeException;

class WorkflowMaxApiException extends RuntimeException
{
    /** @param int $status the HTTP status WorkflowMax answered with, or 0 when it never answered */
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
