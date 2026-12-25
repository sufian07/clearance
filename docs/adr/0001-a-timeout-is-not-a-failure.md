# 1. A timeout is not a failure

**Status:** accepted, 25 December 2026

## Problem

We send an invoice and the connection times out. Either the authority never got it, or it filed the invoice and we missed the answer. The two look the same from here. Sending again risks filing it twice; giving up risks not filing it at all.

## Decision

1. "No clear answer" is a status of its own, `unknown`. Only a clear answer moves an invoice to `accepted` or `rejected`.
2. An `unknown` invoice is never sent again on a guess. We ask the authority about it first, and send again only if the authority says it never arrived.
3. Every submission has a key. Sending again uses the same key, so if the first request turns up late, the authority can recognise the repeat.
4. The database records "sent" **before** the call. If the worker dies halfway, the row still says that an answer is missing, and the next check settles it.
5. The call happens outside any transaction, so a slow authority never holds a database lock.

## Consequences

- An invoice can stay `unknown` while the authority is down. Checks slow from 10 seconds to an hour, and the page says what is happening.
- After five sends that never arrive, it stops and asks for a person.
- This needs an authority that can look up an invoice by our key. If a real one cannot, looking up by supplier and invoice number would have to take its place.
- A 404 counts as "never arrived" only when the body says so too. A 404 from a proxy or a wrong address proves nothing.
