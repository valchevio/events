<?php

declare(strict_types=1);

namespace EventLoaderTask\Service;

use EventLoaderTask\Contract\EventLoaderInterface;
use EventLoaderTask\Contract\EventSourceClientInterface;
use EventLoaderTask\Contract\EventStorageInterface;
use EventLoaderTask\Contract\LockManagerInterface;
use EventLoaderTask\Contract\SleeperInterface;
use EventLoaderTask\Contract\SourceStateRepositoryInterface;
use EventLoaderTask\Model\EventSource;
use Psr\Log\LoggerInterface;

final class EventLoader implements EventLoaderInterface
{
    public const DEFAULT_BATCH_SIZE = 1000;
    public const DEFAULT_MIN_INTERVAL_MS = 200;

    /**
     * @param list<EventSource> $sources
     */
    public function __construct(
        private readonly array $sources,
        private readonly EventSourceClientInterface $sourceClient,
        private readonly EventStorageInterface $storage,
        private readonly SourceStateRepositoryInterface $stateRepository,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger,
        private readonly SleeperInterface $sleeper = new NativeSleeper(),
        private readonly int $batchSize = self::DEFAULT_BATCH_SIZE,
        private readonly int $minIntervalMs = self::DEFAULT_MIN_INTERVAL_MS,
        private readonly int $idleSleepMicroseconds = 10_000,
    ) {
        if ($sources === []) {
            throw new \InvalidArgumentException('At least one event source is required.');
        }

        if ($batchSize < 1 || $batchSize > 1000) {
            throw new \InvalidArgumentException('Batch size must be between 1 and 1000.');
        }

        if ($minIntervalMs < 200) {
            throw new \InvalidArgumentException('Minimum interval must be at least 200 ms.');
        }
    }

    public function run(): void
    {
        while (true) {
            $this->runOneRound();
        }
    }

    /**
     * Executes one round-robin pass over all configured sources.
     *
     * This method is intentionally public to make the core flow easy to test without starting an infinite loop.
     */
    public function runOneRound(): void
    {
        foreach ($this->sources as $source) {
            $this->loadSource($source);
        }
    }

    private function loadSource(EventSource $source): void
    {
        $lock = $this->lockManager->acquire($this->lockKey($source));

        if ($lock === null) {
            $this->logger->debug('Source is currently locked by another loader.', [
                'source' => $source->name,
            ]);

            $this->sleeper->sleepMicroseconds($this->idleSleepMicroseconds);
            return;
        }

        try {
            $state = $this->stateRepository->get($source->name);
            $this->waitUntilSourceMayBeRequested($state->lastRequestedAt);

            $requestedAt = new \DateTimeImmutable();
            $this->stateRepository->markRequested($source->name, $requestedAt);

            $events = $this->sourceClient->fetchAfter(
                $source,
                $state->lastStoredEventId,
                $this->batchSize,
            );

            if ($events === []) {
                return;
            }

            $this->storage->store($source, $events);

            $lastEvent = $events[array_key_last($events)];
            $this->stateRepository->updateLastStoredEventId($source->name, $lastEvent->id);
        } catch (\Throwable $exception) {
            $this->logger->warning('Event source is unavailable. Skipping source.', [
                'source' => $source->name,
                'exception' => $exception,
            ]);
        } finally {
            $lock->release();
        }
    }

    private function waitUntilSourceMayBeRequested(?\DateTimeImmutable $lastRequestedAt): void
    {
        if ($lastRequestedAt === null) {
            return;
        }

        $elapsedMicroseconds = $this->microtimeNow() - $this->dateTimeToMicrotime($lastRequestedAt);
        $requiredMicroseconds = $this->minIntervalMs * 1000;
        $remainingMicroseconds = $requiredMicroseconds - $elapsedMicroseconds;

        if ($remainingMicroseconds > 0) {
            $this->sleeper->sleepMicroseconds((int) $remainingMicroseconds);
        }
    }

    private function lockKey(EventSource $source): string
    {
        return 'event-source:' . $source->name;
    }

    private function microtimeNow(): float
    {
        return microtime(true) * 1_000_000;
    }

    private function dateTimeToMicrotime(\DateTimeImmutable $dateTime): float
    {
        return (float) $dateTime->format('U.u') * 1_000_000;
    }
}
