<?php

declare(strict_types=1);

namespace App\Filing;

enum AnswerKind
{
    case Accepted;
    case Rejected;
    /** Received, but not decided yet. */
    case Pending;
    /** The authority says it does not have this filing. */
    case NotFound;
    /** Timeout, broken connection, server error, nonsense: we learned nothing. */
    case Unclear;
}
