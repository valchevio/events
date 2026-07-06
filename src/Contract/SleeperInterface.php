<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

interface SleeperInterface
{
    public function sleepMicroseconds(int $microseconds): void;
}
