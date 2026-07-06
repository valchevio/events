# Event Loading Mechanism Design

## Goal

This project implements the core coordination logic for an event loading system.

The system polls multiple remote event sources and stores retrieved events in centralized storage. Multiple loader instances may run at the same time, possibly on different servers.

The most important requirement is not only to avoid duplicate database writes, but to avoid duplicate network transportation of the same event from the same source.

## Domain assumptions

Each event source:

- has a unique name;
- exposes immutable events;
- uses integer event IDs;
- guarantees that later events have larger IDs;
- allows clients to request events after a known ID;
- returns events sorted by ascending ID;
- returns at most 1,000 events per request.

Conceptually, each source behaves like this:

```sql
SELECT * FROM events WHERE id > ? ORDER BY id LIMIT 1000
```

## Main components

### EventSourceClientInterface

Responsible for retrieving events from a remote source.

The interface is protocol-independent. A real implementation may use HTTP, gRPC, SOAP, files, or another transport mechanism.

### EventStorageInterface

Responsible for storing events in the central database.

The storage implementation is intentionally not included. The task states that if the storage method completes without throwing an exception, the data is considered reliably persisted.

### SourceStateRepositoryInterface

Stores the per-source loading state:

- source name;
- last stored event ID;
- timestamp of the last request to the source.

This state must be stored in shared durable storage in a real deployment, because multiple loader instances may run on different servers.

### LockManagerInterface

Responsible for acquiring a distributed per-source lock.

The lock is required because two loader instances must not read the same source cursor and request the same event range at the same time.

A production implementation could use:

- Redis lock with TTL and renewal;
- PostgreSQL advisory locks;
- MySQL `GET_LOCK`;
- Symfony Lock component with a shared backend.

### EventLoader

The only real service implemented in this project.

It coordinates the loading flow:

1. Iterate over sources in round-robin order.
2. Acquire a distributed lock for the current source.
3. Read the source state.
4. Ensure at least 200 ms passed since the previous request to the same source.
5. Mark the source as requested.
6. Fetch events after the last stored event ID.
7. Store the returned events.
8. Update the last stored event ID.
9. Release the lock.

## Why the lock covers the network request

The task defines a conflict as follows:

> If an event from a source with a specific identifier is transported over the network more than once during the system's operation, a conflict has occurred.

Therefore, it is not enough to rely on database uniqueness or idempotent inserts.

The lock must cover the whole critical section:

```text
read cursor -> request source -> store events -> update cursor
```

If the lock only protected storage, two loaders could still make the same network request and receive the same events. That would violate the requirement even if only one database insert succeeded.

## 200 ms request interval

The timestamp of the last request is part of the shared source state.

After acquiring the per-source lock, the loader checks `lastRequestedAt`. If less than 200 ms passed, it waits for the remaining time before making the next request.

This check is done while the lock is held. That ensures another loader cannot bypass the interval check from a different server.

## Error handling

If requesting a source fails, the loader:

- catches the exception;
- logs a warning;
- skips the source;
- releases the lock;
- continues with the next source.

Database exceptions are intentionally not caught because the task explicitly says they do not need to be handled.

## Stale locks and production concerns

A real distributed lock implementation should protect against stale locks.

For example, if a loader acquires a lock and then crashes, the lock must not block the source forever.

In production, this would usually be handled with:

- lock TTL;
- lock renewal / heartbeat for long-running operations;
- request timeouts;
- careful TTL selection so the lock does not expire while a request is still in progress.

These mechanisms are intentionally outside the current implementation because the task asks for the minimal core design, not full infrastructure.

## Trade-offs

Holding a lock during a network request reduces concurrency for a single source. This is intentional.

The requirement prioritizes avoiding duplicate network transportation over maximizing throughput. Different sources can still be processed in parallel by different loaders because locks are per source, not global.

## Why plain PHP

The solution uses plain PHP 8.1+ because the task is mainly about architecture and coordination. A full framework would add unnecessary structure and hide the important design decisions.

The project uses only:

- PSR-4 autoloading;
- PSR-3 logger interface;
- PHPUnit for optional tests.
