<?php

declare(strict_types=1);

namespace EventLoaderTask\Service;

use EventLoaderTask\Contract\SleeperInterface;

final class NativeSleeper implements SleeperInterface
{
    public function sleepMicroseconds(int $microseconds): void
    {
        if ($microseconds <= 0) {
            return;
        }

        usleep($microseconds);
    }
}
