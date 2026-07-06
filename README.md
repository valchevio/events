# Event Loader Task

Minimal PHP 8.1+ solution for the event loading mechanism design task.

## What this project contains

This project defines the core interfaces and implements the main loader flow.

Implemented:

- `EventLoaderTask\Service\EventLoader`

Defined as interfaces:

- `EventSourceClientInterface`
- `EventStorageInterface`
- `SourceStateRepositoryInterface`
- `LockManagerInterface`
- `LockInterface`
- `SleeperInterface`
- `EventLoaderInterface`

Models:

- `Event`
- `EventSource`
- `SourceState`

Docs:

- `DESIGN.md` explains the architectural decisions and trade-offs.

## Requirements

- PHP 8.1 or later
- Composer
- PHPUnit

## Installation

```bash
composer install
```

## Running tests

```bash
composer test
```

or directly:

```bash
vendor/bin/phpunit
```

## Core idea

The loader polls event sources in round-robin order.

For each source, it acquires a distributed per-source lock before reading the cursor and making a network request.

This prevents two loader instances from requesting the same event range from the same source.

The critical section is:

```text
read source state
wait until 200 ms interval is satisfied
mark source as requested
fetch events after last stored ID
store events
update last stored ID
```

## Why a distributed lock is needed

Multiple loader instances can run at the same time, even on different servers.

Without a distributed lock, two instances could both read the same last stored event ID and make the same request:

```text
GET /events?after=100
```

Both would receive the same events, which violates the task requirement.

## What is intentionally not implemented

This project does not implement:

- real network clients;
- real database storage;
- real distributed locking;
- caching;
- framework integration;
- deployment scripts.

Those parts are represented by interfaces because the task asks to implement only the main event loading flow.

## Suggested production implementations

For `LockManagerInterface`:

- Redis lock with TTL and renewal;
- PostgreSQL advisory locks;
- MySQL `GET_LOCK`;
- Symfony Lock component with shared storage.

For `SourceStateRepositoryInterface`:

- relational database table keyed by source name;
- transactional updates;
- durable storage shared by all loader instances.

For `EventStorageInterface`:

- database table with a unique key on `(source_name, event_id)` as an additional safety net.

The unique database key is useful, but it does not replace the distributed lock because the task forbids duplicate network transportation, not only duplicate storage.

## Notes for discussion

The loader waits for the remaining part of the 200 ms interval while holding the source lock. This is deliberate: it prevents another loader on another server from bypassing the interval check.

The lock should have TTL and renewal in a real implementation to avoid stale locks if a process crashes.
