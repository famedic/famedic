<?php

namespace App\Services\Blog;

use RuntimeException;

class BlogAiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502)
    {
        parent::__construct($message);
    }
}
