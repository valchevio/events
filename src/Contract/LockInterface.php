<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

interface LockInterface
{
    public function release(): void;
}
