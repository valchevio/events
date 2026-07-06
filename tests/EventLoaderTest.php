<?php

declare(strict_types=1);

namespace EventLoaderTask\Tests;

use EventLoaderTask\Contract\EventSourceClientInterface;
use EventLoaderTask\Contract\EventStorageInterface;
use EventLoaderTask\Contract\LockInterface;
use EventLoaderTask\Contract\LockManagerInterface;
use EventLoaderTask\Contract\SleeperInterface;
use EventLoaderTask\Contract\SourceStateRepositoryInterface;
use EventLoaderTask\Model\Event;
use EventLoaderTask\Model\EventSource;
use EventLoaderTask\Model\SourceState;
use EventLoaderTask\Service\EventLoader;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

final class EventLoaderTest extends TestCase
{
    public function testItFetchesStoresAndUpdatesSourceState(): void
    {
        $source = new EventSource('source-a');
        $client = new FakeSourceClient([
            'source-a' => [new Event(11), new Event(12)],
        ]);
        $storage = new FakeStorage();
        $state = new InMemorySourceStateRepository([
            'source-a' => new SourceState('source-a', 10),
        ]);

        $loader = new EventLoader(
            [$source],
            $client,
            $storage,
            $state,
            new InMemoryLockManager(),
            new FakeLogger(),
            new FakeSleeper(),
        );

        $loader->runOneRound();

        self::assertSame([['source-a', 10, 1000]], $client->requests);
        self::assertSame([11, 12], array_map(static fn (Event $event): int => $event->id, $storage->stored['source-a']));
        self::assertSame(12, $state->get('source-a')->lastStoredEventId);
    }

    public function testItSkipsSourceWhenLockCannotBeAcquired(): void
    {
        $source = new EventSource('source-a');
        $client = new FakeSourceClient(['source-a' => [new Event(1)]]);

        $loader = new EventLoader(
            [$source],
            $client,
            new FakeStorage(),
            new InMemorySourceStateRepository(),
            new DenyingLockManager(),
            new FakeLogger(),
            new FakeSleeper(),
        );

        $loader->runOneRound();

        self::assertSame([], $client->requests);
    }

    public function testItLogsAndContinuesWhenSourceFails(): void
    {
        $source = new EventSource('source-a');
        $logger = new FakeLogger();

        $loader = new EventLoader(
            [$source],
            new FailingSourceClient(),
            new FakeStorage(),
            new InMemorySourceStateRepository(),
            new InMemoryLockManager(),
            $logger,
            new FakeSleeper(),
        );

        $loader->runOneRound();

        self::assertCount(1, $logger->warnings);
        self::assertSame('Event source is unavailable. Skipping source.', $logger->warnings[0]['message']);
    }

    public function testItRespectsMinimumIntervalBetweenRequestsToSameSource(): void
    {
        $source = new EventSource('source-a');
        $sleeper = new FakeSleeper();
        $lastRequestedAt = new \DateTimeImmutable('now - 100 milliseconds');

        $loader = new EventLoader(
            [$source],
            new FakeSourceClient(['source-a' => []]),
            new FakeStorage(),
            new InMemorySourceStateRepository([
                'source-a' => new SourceState('source-a', 0, $lastRequestedAt),
            ]),
            new InMemoryLockManager(),
            new FakeLogger(),
            $sleeper,
        );

        $loader->runOneRound();

        self::assertNotEmpty($sleeper->sleepCalls);
        self::assertGreaterThan(0, $sleeper->sleepCalls[0]);
    }
}

final class FakeSourceClient implements EventSourceClientInterface
{
    /** @var list<array{string, int, int}> */
    public array $requests = [];

    /**
     * @param array<string, list<Event>> $eventsBySource
     */
    public function __construct(private readonly array $eventsBySource)
    {
    }

    public function fetchAfter(EventSource $source, int $afterEventId, int $limit): array
    {
        $this->requests[] = [$source->name, $afterEventId, $limit];

        return $this->eventsBySource[$source->name] ?? [];
    }
}

final class FailingSourceClient implements EventSourceClientInterface
{
    public function fetchAfter(EventSource $source, int $afterEventId, int $limit): array
    {
        throw new \RuntimeException('Network failure.');
    }
}

final class FakeStorage implements EventStorageInterface
{
    /** @var array<string, list<Event>> */
    public array $stored = [];

    public function store(EventSource $source, array $events): void
    {
        $this->stored[$source->name] = array_merge($this->stored[$source->name] ?? [], $events);
    }
}

final class InMemorySourceStateRepository implements SourceStateRepositoryInterface
{
    /** @var array<string, SourceState> */
    private array $states;

    /**
     * @param array<string, SourceState> $states
     */
    public function __construct(array $states = [])
    {
        $this->states = $states;
    }

    public function get(string $sourceName): SourceState
    {
        return $this->states[$sourceName] ?? new SourceState($sourceName);
    }

    public function markRequested(string $sourceName, \DateTimeImmutable $requestedAt): void
    {
        $current = $this->get($sourceName);
        $this->states[$sourceName] = new SourceState($sourceName, $current->lastStoredEventId, $requestedAt);
    }

    public function updateLastStoredEventId(string $sourceName, int $lastStoredEventId): void
    {
        $current = $this->get($sourceName);
        $this->states[$sourceName] = new SourceState($sourceName, $lastStoredEventId, $current->lastRequestedAt);
    }
}

final class InMemoryLockManager implements LockManagerInterface
{
    public function acquire(string $key): ?LockInterface
    {
        return new InMemoryLock();
    }
}

final class DenyingLockManager implements LockManagerInterface
{
    public function acquire(string $key): ?LockInterface
    {
        return null;
    }
}

final class InMemoryLock implements LockInterface
{
    public bool $released = false;

    public function release(): void
    {
        $this->released = true;
    }
}

final class FakeSleeper implements SleeperInterface
{
    /** @var list<int> */
    public array $sleepCalls = [];

    public function sleepMicroseconds(int $microseconds): void
    {
        $this->sleepCalls[] = $microseconds;
    }
}

final class FakeLogger extends AbstractLogger
{
    /** @var list<array{message: string, context: array<string, mixed>}> */
    public array $warnings = [];

    /** @param array<string, mixed> $context */
    public function log($level, \Stringable|string $message, array $context = []): void
    {
        if ($level === 'warning') {
            $this->warnings[] = [
                'message' => (string) $message,
                'context' => $context,
            ];
        }
    }
}
