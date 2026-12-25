# 2. The queue lives in the same database

**Status:** accepted, 25 December 2026

## Problem

Saving an invoice and queuing it for filing are two writes. With a separate queue such as Redis or RabbitMQ, a crash between them leaves an invoice that is never filed, or a message about an invoice that does not exist.

## Decision

Use Messenger's Doctrine transport on the same connection. The invoice and its message are committed in one transaction, so both exist or neither does.

## Consequences

- No extra service to run.
- The queue shares the database's capacity. That is fine for thousands of invoices an hour, but not for a very busy system. That would need a separate queue plus an outbox table.
- Messages can be delivered more than once, so every handler checks the invoice's status under a row lock before it acts.
