<?php

declare(strict_types=1);

namespace EventLoaderTask\Model;

final class SourceState
{
    public function __construct(
        public readonly string $sourceName,
        public readonly int $lastStoredEventId = 0,
        public readonly ?\DateTimeImmutable $lastRequestedAt = null,
    ) {
        if ($sourceName === '') {
            throw new \InvalidArgumentException('Source name cannot be empty.');
        }

        if ($lastStoredEventId < 0) {
            throw new \InvalidArgumentException('Last stored event ID cannot be negative.');
        }
    }
}
