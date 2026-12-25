<?php

declare(strict_types=1);

namespace App\FakeAuthority;

/** Customer tax IDs that make the fake authority misbehave. Any other ID is accepted. */
enum Scenario: string
{
    case Accept = 'TEST-ACCEPT';
    case Reject = 'TEST-REJECT';
    case Slow = 'TEST-SLOW';
    case Lost = 'TEST-LOST';
    case Pending = 'TEST-PENDING';

    public function label(): string
    {
        return match ($this) {
            self::Accept => 'Accepted straight away',
            self::Reject => 'Rejected',
            self::Slow => 'Filed, but the answer times out',
            self::Lost => 'Lost on the way',
            self::Pending => 'Decided later',
        };
    }
}
