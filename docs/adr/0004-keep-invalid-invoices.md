# 4. Bad shape is refused, bad content is kept

**Status:** accepted, 25 December 2026

## Decision

- A request with the wrong **shape** (a missing field, text where a date belongs) gets a 422 and is not stored. The calling program has a bug, and there is nothing useful to keep.
- An invoice with wrong **content** (totals that do not add up, a date in the future) is stored as `invalid`, with every problem listed. Someone has to fix it, so it must not disappear.

## Consequences

- Callers must read `status` in the response: a 201 means "stored", not "correct".
- The supplier's tax ID and the invoice number identify an invoice, so a correction cannot change them. An invoice stored with a wrong number has to be sent again as a new one.
