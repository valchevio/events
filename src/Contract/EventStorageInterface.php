<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

use EventLoaderTask\Model\Event;
use EventLoaderTask\Model\EventSource;

interface EventStorageInterface
{
    /**
     * Persist events retrieved from a source.
     *
     * The task assumes that if this method finishes without throwing, the data is reliably stored.
     *
     * @param list<Event> $events
     */
    public function store(EventSource $source, array $events): void;
}
