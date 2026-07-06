<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

use EventLoaderTask\Model\SourceState;

interface SourceStateRepositoryInterface
{
    public function get(string $sourceName): SourceState;

    public function markRequested(string $sourceName, \DateTimeImmutable $requestedAt): void;

    public function updateLastStoredEventId(string $sourceName, int $lastStoredEventId): void;
}
