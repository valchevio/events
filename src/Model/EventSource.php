<?php

declare(strict_types=1);

namespace EventLoaderTask\Model;

final class EventSource
{
    public function __construct(
        public readonly string $name,
    ) {
        if ($name === '') {
            throw new \InvalidArgumentException('Event source name cannot be empty.');
        }
    }
}
