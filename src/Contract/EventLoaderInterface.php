<?php

declare(strict_types=1);

namespace EventLoaderTask\Contract;

interface EventLoaderInterface
{
    /**
     * Start the infinite round-robin loading loop.
     */
    public function run(): void;
}
