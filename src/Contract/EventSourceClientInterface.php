<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

use EventLoaderTask\Model\Event;
use EventLoaderTask\Model\EventSource;

interface EventSourceClientInterface
{
    /**
     * Fetch events from the given source with ID greater than $afterEventId.
     *
     * Implementations may use HTTP, gRPC, SOAP, files, or any other protocol.
     * Returned events must be sorted by ascending ID.
     *
     * @return list<Event>
     *
     * @throws \Throwable When the remote source is unavailable or the request fails.
     */
    public function fetchAfter(EventSource $source, int $afterEventId, int $limit): array;
}
