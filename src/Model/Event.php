<?php

declare(strict_types=1);

namespace EventLoaderTask\Model;

final class Event
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public readonly int $id,
        public readonly array $payload = [],
    ) {
        if ($id < 1) {
            throw new \InvalidArgumentException('Event ID must be a positive integer.');
        }
    }
}
