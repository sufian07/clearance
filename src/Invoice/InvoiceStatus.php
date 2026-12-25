<?php

declare(strict_types=1);

namespace App\Invoice;

enum InvoiceStatus: string
{
    case Received = 'received';
    case Invalid = 'invalid';
    case Ready = 'ready';
    case Submitted = 'submitted';
    case Unknown = 'unknown';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
