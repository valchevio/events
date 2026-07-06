<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

interface LockManagerInterface
{
    /**
     * Try to acquire a distributed lock.
     *
     * Returns null if another loader instance currently owns the lock.
     */
    public function acquire(string $key): ?LockInterface;
}
