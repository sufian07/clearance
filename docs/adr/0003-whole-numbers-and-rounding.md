# 3. Whole numbers, and tax rounded once per rate

**Status:** accepted, 25 December 2026

## Decision

- Money is stored as whole cents, quantities as thousandths and tax rates as hundredths of a percent. The API takes them as text (`"19.99"`), because a JSON number may become a float on the way.
- Each line's net amount is rounded to the cent. Tax is then worked out once per rate, on the total for that rate, and rounded half up.

## Why not tax per line?

Rounding every line adds up. Three lines of 0.33 at 20% give 0.21 when each line is rounded, but 0.20 on their total of 0.99.

## Consequences

- Only currencies with two decimal places are accepted.
- A caller who rounds per line will sometimes be a cent out. The invoice is kept as `invalid`, with both figures in the message.
